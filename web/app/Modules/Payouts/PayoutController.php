<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** For a member: move money to the bank, with the amount after tax first. */
final class PayoutController
{
    public function __construct(private readonly Cashier $cashier, private readonly Settings $settings, private readonly Ways $ways) {}

    public function index(#[CurrentUser] User $user, Ledger $ledger): Response
    {
        $sums = $ledger->of($user->id);
        $profile = Profile::query()->where('user_id', $user->id)->first();
        $all = Withdrawal::query()->where('user_id', $user->id)->orderByDesc('id')->limit(60)->get();
        $papers = TaxPaper::query()->where('user_id', $user->id)->orderByDesc('id')->limit(80)->get()->groupBy('withdrawal_id');
        $year = TaxPaper::query()->toBase()->where('user_id', $user->id)->where('at', '>=', Tax::yearStart())->selectRaw('coalesce(sum(net), 0) as net, coalesce(sum(held), 0) as held, coalesce(sum(gst), 0) as gst')->firstOrFail();

        $parts = $ledger->madeOf($user->id, array_values($all->map(fn (Withdrawal $one): string => "payout:{$one->id}")->all()));
        $way = $profile === null ? 'bank' : $this->ways->of($profile);

        return Inertia::render('payouts/index', [
            'way' => $way, 'stripe' => $profile === null || ! $this->ways->isOn('stripe') ? null : ['isReady' => $profile->stripe_at !== null, 'isStarted' => $profile->stripe_id !== null, 'note' => $profile->stripe_note],
            'available' => $sums['ready'], 'leaving' => $sums['leaving'], 'least' => (int) $this->settings->get('payouts.least') * 100, 'most' => (int) $this->settings->get('payouts.most') * 100, 'days' => (int) $this->settings->get('payouts.bank-days'),
            'year' => ['net' => (int) $year->net, 'held' => (int) $year->held, 'gst' => (int) $year->gst],
            'details' => $profile === null ? null : ['status' => $profile->status, 'reason' => $profile->reason, 'name' => $profile->name, 'kind' => Profile::KINDS[$profile->kind], 'abn' => $profile->abn, 'gst' => $profile->gst, 'bankEnd' => $profile->bank_end, 'from' => $this->cashier->from($profile, $way)->gt(now()->addMinute()) ? $this->cashier->from($profile, $way)->toIso8601String() : null],
            'payments' => $all->map(fn (Withdrawal $one): array => ['id' => $one->id, 'way' => $one->way, 'number' => $one->number(), 'status' => $one->status, 'label' => $one->label(), 'parts' => $parts["payout:{$one->id}"] ?? [], 'gross' => $one->gross, 'gst' => $one->gst_on_top ? $one->gst : 0, 'held' => $one->held, 'net' => $one->net, 'bankEnd' => mb_substr($one->to['number'], -3), 'at' => $one->created_at->toIso8601String(), 'from' => $one->status === 'asked' && $one->from_at->isFuture() ? $one->from_at->toIso8601String() : null, 'paidAt' => $one->paid_at?->toIso8601String(), 'reason' => $one->status === 'failed' ? $one->reason : null, 'papers' => ($papers[$one->id] ?? collect())->map(fn (TaxPaper $paper): array => ['id' => $paper->id, 'number' => $paper->number(), 'label' => TaxPaper::KINDS[$paper->kind]])->values()]),
        ]);
    }

    /** What the bank gets, while the person types. */
    public function sum(#[CurrentUser] User $user, Request $request, Tax $tax): JsonResponse
    {
        $cents = (int) $request->validate(['cents' => ['required', 'integer', 'min:1', 'max:100000000']])['cents'];
        $profile = Profile::query()->where('user_id', $user->id)->firstOrFail();
        $sum = $tax->of($profile, $cents);

        return response()->json(['gross' => $cents, 'gst' => $sum['onTop'] ? $sum['gst'] : 0, 'held' => $sum['held'], 'net' => $sum['net'], 'why' => $sum['why']]);
    }

    public function ask(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $one = $this->cashier->ask($user, (int) $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000']], ['amount.required' => 'Type an amount.', 'amount.min' => 'Type an amount.'])['amount']);

        return redirect('/payout')->with('message', 'We have your request. We check it, and send '.Cashier::money($one->net).' to your bank. You get an email when it is there.');
    }

    public function cancel(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->cashier->cancel(Withdrawal::query()->where('user_id', $user->id)->findOrFail($id));

        return redirect('/payout')->with('message', 'Cancelled. The money is in your wallet again.');
    }

    public function paper(#[CurrentUser] User $user, Papers $papers, int $id): HttpResponse
    {
        return $papers->pdf(TaxPaper::query()->where('user_id', $user->id)->findOrFail($id));
    }
}
