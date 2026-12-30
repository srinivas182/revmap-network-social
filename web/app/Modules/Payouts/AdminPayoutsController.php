<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Platform\Support\Sheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** For SRE: one person prepares payments, another agrees, and everyone sees how far they are. */
final class AdminPayoutsController
{
    public function __construct(private readonly Cashier $cashier, private readonly Signs $signs) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $asked = Withdrawal::query()->with('user:id,name,email')->where('status', 'asked')->orderBy('from_at')->orderBy('id')->limit(100)->get();
        $sums = Withdrawal::query()->toBase()->selectRaw("coalesce(sum(net) filter (where status = 'asked'), 0) as asked, count(distinct user_id) filter (where status = 'asked') as asked_people, coalesce(sum(net) filter (where status in ('prepared', 'sending', 'sent')), 0) as moving, coalesce(sum(net) filter (where status = 'paid' and paid_at >= ?), 0) as paid, count(*) filter (where status = 'failed' and returned_at >= ?) as failed", [now()->subDays(30), now()->subDays(30)])->firstOrFail();
        $months = TaxPaper::query()->toBase()->where('at', '>=', now('Australia/Melbourne')->startOfMonth()->subMonths(5))->selectRaw("to_char(at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, sum(net) as net")->groupBy('month')->pluck('net', 'month');

        return Inertia::render('payouts/admin', [
            'missing' => $this->cashier->missing(), 'numbers' => ['asked' => (int) $sums->asked, 'people' => (int) $sums->asked_people, 'moving' => (int) $sums->moving, 'paid' => (int) $sums->paid, 'failed' => (int) $sums->failed, 'held' => (int) TaxPaper::query()->where('at', '>=', Tax::yearStart())->sum('held')],
            'asked' => $asked->map(fn (Withdrawal $one): array => [...$this->told($one), 'isMine' => $one->user_id === $user->id, 'from' => $one->from_at->isFuture() ? $one->from_at->toIso8601String() : null]),
            'batches' => Batch::query()->orderByRaw("status in ('prepared', 'stuck') desc")->orderByDesc('id')->limit(20)->get()->map(fn (Batch $one): array => $this->batch($one)),
            'months' => array_map(fn (int $ago): array => ['at' => $at = now('Australia/Melbourne')->startOfMonth()->subMonths($ago)->format('Y-m'), 'net' => (int) ($months[$at] ?? 0)], range(5, 0)),
            'details' => Profile::query()->with('user:id,name')->where('status', 'waiting')->orderBy('updated_at')->limit(50)->get()->map(fn (Profile $one): array => ['id' => $one->id, 'name' => $one->user->name, 'kind' => Profile::KINDS[$one->kind], 'doubts' => $one->doubts ?? []]),
            'year' => (int) Tax::yearStart()->setTimezone('Australia/Melbourne')->format('Y'),
        ]);
    }

    public function prepare(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer']], ['ids.required' => 'Choose at least one payment.'])['ids'];
        $batch = $this->cashier->prepare(array_map(intval(...), array_values($ids)), $user);

        return redirect("/admin/payouts/batches/{$batch->id}")->with('message', 'Prepared. Another person must agree now.');
    }

    public function now(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->cashier->skipWait(Withdrawal::query()->findOrFail($id), $user, $this->reason($request));

        return back()->with('message', 'You can choose this payment now.');
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $batch = Batch::query()->with('withdrawals.user:id,name,email')->findOrFail($id);
        $names = User::query()->whereKey($batch->hands())->pluck('name', 'id');

        return Inertia::render('payouts/batch', [
            'batch' => [...$this->batch($batch), 'needs' => $batch->needs, 'problem' => $batch->problem, 'reason' => $batch->reason, 'outside' => $batch->outside_id, 'hands' => array_map(fn (int $one, int $at): array => ['name' => $names[$one] ?? 'Someone who left', 'did' => $at === 0 ? 'Prepared it' : 'Agreed'], $batch->hands(), array_keys($batch->hands()))],
            'payments' => $batch->withdrawals->sortBy('id')->map($this->told(...))->values(), 'missing' => $batch->status === 'prepared' ? $this->cashier->missing() : [],
            'why' => match (true) {
                $batch->status !== 'prepared' => null, in_array($user->id, $batch->hands(), true) => 'You already had a part in this. Another person must agree.', $batch->withdrawals->contains('user_id', $user->id) => 'One of these payments is for you. Another person must agree.', default => null,
            },
        ]);
    }

    public function agree(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $batch = $this->cashier->agree(Batch::query()->findOrFail($id), $user);

        return back()->with('message', $batch->status === 'sending' ? 'Agreed. The money is on its way.' : 'Agreed. This is a large payment, so one more person must agree.');
    }

    public function back(Request $request, int $id): RedirectResponse
    {
        $this->cashier->back(Batch::query()->findOrFail($id), $this->reason($request));

        return redirect('/admin/payouts')->with('message', 'Sent back. The payments are in the list again.');
    }

    public function again(int $id): RedirectResponse
    {
        $this->cashier->again(Batch::query()->findOrFail($id));

        return back()->with('message', 'We try again now. Nobody is paid twice.');
    }

    public function stop(Request $request, Airwallex $bank, int $id): RedirectResponse
    {
        $this->cashier->stop(Batch::query()->findOrFail($id), $bank, $this->reason($request));

        return redirect('/admin/payouts')->with('message', 'Taken back. The payments are in the list again.');
    }

    public function refuse(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Withdrawal::query()->findOrFail($id);
        abort_if($one->user_id === $user->id, 403);
        $this->cashier->refuse($one, $this->reason($request));

        return back()->with('message', 'The money is in their wallet again, and they read your reason.');
    }

    public function person(int $id): Response
    {
        $one = Profile::query()->with('user:id,name,email')->findOrFail($id);

        return Inertia::render('payouts/person', ['person' => ['id' => $one->id, 'member' => $one->user->name, 'email' => $one->user->email, 'kind' => Profile::KINDS[$one->kind], 'name' => $one->name, 'address' => implode(', ', $one->address), 'abn' => $one->abn, 'abnName' => $one->abn_name, 'gst' => $one->gst, 'statement' => $one->statement, 'words' => $one->signed_words, 'signedBy' => $one->signed_by, 'drawn' => $one->signed_drawing, 'signedAt' => $one->signed_at->toIso8601String(), 'bank' => $one->bank, 'status' => $one->status, 'doubts' => $one->doubts ?? [], 'reason' => $one->reason, 'askGst' => $one->abn !== null && $one->abn_name === null]]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Registry $registry, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'gst' => ['nullable', 'boolean'], 'reason' => ['required_if:ok,false', 'nullable', 'string', 'min:5', 'max:300']], ['reason.required_if' => 'Tell them what to change.']);
        $registry->decide(Profile::query()->with('user')->where('status', 'waiting')->findOrFail($id), (bool) $input['ok'], isset($input['gst']) ? (bool) $input['gst'] : null, $input['reason'] ?? null, $user);

        return redirect('/admin/payouts')->with('message', 'Saved. They hear from us.');
    }

    /** Every paper of a tax year, for the accountant and the tax office. */
    public function table(int $year): StreamedResponse
    {
        [$from, $to] = [Tax::yearStart($year), Tax::yearStart($year + 1)];
        $rows = function () use ($from, $to): iterable {
            foreach (TaxPaper::query()->with('withdrawal')->where('at', '>=', $from)->where('at', '<', $to)->lazyById(500) as $one) {
                $who = $one->data['from'];

                yield [$one->number(), TaxPaper::KINDS[$one->kind], $one->at->setTimezone('Australia/Melbourne')->toDateString(), $one->user_id, $who['name'], $who['abn'] ?? '', implode(', ', $who['address']), $who['statement'] === 'hobby' ? 'Signed: hobby or private' : '', $one->gross / 100, $one->gst / 100, $one->data['onTop'] ? 'on top' : 'inside', $one->held / 100, $one->net / 100, $one->withdrawal->number()];
            }
        };

        return Sheet::download("sre-payments-{$year}-".($year + 1).'.csv', ['Number', 'Paper', 'Date', 'Member number', 'Name', 'ABN', 'Address', 'Without ABN', 'Rewards', 'GST', 'GST is', 'Held back', 'Paid to bank', 'Payment'], $rows());
    }

    public function paper(Papers $papers, int $id): HttpResponse
    {
        return $papers->pdf(TaxPaper::query()->findOrFail($id));
    }

    private function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];
    }

    /** @return array<string, mixed> */
    private function batch(Batch $one): array
    {
        return ['id' => $one->id, 'number' => $one->number(), 'status' => $one->status, 'label' => Batch::LABELS[$one->status], 'people' => $one->people, 'cents' => $one->cents, 'at' => $one->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function told(Withdrawal $one): array
    {
        return ['id' => $one->id, 'number' => $one->number(), 'name' => $one->user->name ?? 'A closed account', 'email' => $one->user?->email, 'to' => $one->to['name'], 'bankEnd' => mb_substr($one->to['number'], -3), 'abn' => $one->to['abn'], 'gross' => $one->gross, 'gst' => $one->gst_on_top ? $one->gst : 0, 'held' => $one->held, 'net' => $one->net, 'status' => $one->status, 'label' => $one->label(), 'reason' => $one->reason, 'at' => $one->created_at->toIso8601String(), 'signs' => in_array($one->status, ['asked', 'prepared'], true) ? $this->signs->of($one) : []];
    }
}
