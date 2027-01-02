<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Audit\Audit;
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
    public function __construct(private readonly Cashier $cashier, private readonly Signs $signs, private readonly Ways $ways, private readonly Ledger $ledger) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $asked = Withdrawal::query()->with('user:id,name,email')->where('status', 'asked')->orderBy('from_at')->orderBy('id')->limit(100)->get();
        $checks = Profile::query()->whereIn('user_id', $asked->pluck('user_id'))->where('status', '<>', 'ok')->pluck('id', 'user_id');
        $sums = Withdrawal::query()->toBase()->selectRaw("coalesce(sum(net) filter (where status = 'asked'), 0) as asked, count(distinct user_id) filter (where status = 'asked') as asked_people, coalesce(sum(net) filter (where status in ('prepared', 'sending', 'sent')), 0) as moving, coalesce(sum(net) filter (where status = 'paid' and paid_at >= ?), 0) as paid, count(*) filter (where status = 'failed' and returned_at >= ?) as failed", [now()->subDays(30), now()->subDays(30)])->firstOrFail();
        $months = TaxPaper::query()->toBase()->where('at', '>=', now('Australia/Melbourne')->startOfMonth()->subMonths(5))->selectRaw("to_char(at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, sum(net) as net")->groupBy('month')->pluck('net', 'month');

        return Inertia::render('payouts/admin', [
            'missing' => $this->cashier->missing(), 'ways' => $this->ways->all(), 'numbers' => ['asked' => (int) $sums->asked, 'people' => (int) $sums->asked_people, 'moving' => (int) $sums->moving, 'paid' => (int) $sums->paid, 'failed' => (int) $sums->failed, 'held' => (int) TaxPaper::query()->where('at', '>=', Tax::yearStart())->sum('held')],
            'asked' => $asked->map(fn (Withdrawal $one): array => [...$this->told($one), 'isMine' => $one->user_id === $user->id, 'check' => $checks[$one->user_id] ?? null, 'from' => $one->from_at->isFuture() ? $one->from_at->toIso8601String() : null]),
            'batches' => Batch::query()->orderByRaw("(status in ('prepared', 'stuck') or (status = 'sent' and way = 'bank')) desc")->orderByDesc('id')->limit(20)->get()->map(fn (Batch $one): array => $this->batch($one)),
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

        return back()->with('message', 'The wait is over. Nothing is paid yet: tick this payment and press Prepare. Another person agrees after that.');
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $batch = Batch::query()->with('withdrawals.user:id,name,email')->findOrFail($id);
        $names = User::query()->whereKey($batch->hands())->pluck('name', 'id');

        return Inertia::render('payouts/batch', [
            'batch' => [...$this->batch($batch), 'needs' => $batch->needs, 'problem' => $batch->problem, 'reason' => $batch->reason, 'atDesk' => $batch->isAtDesk(), 'files' => $batch->files, 'fileAt' => $batch->file_at?->toIso8601String(), 'fileBy' => $batch->file_by === null ? null : User::query()->whereKey($batch->file_by)->value('name'), 'receipt' => $batch->receipt, 'mayReturn' => $batch->way === 'bank' && in_array($batch->status, ['sent', 'done'], true), 'hands' => array_map(fn (int $one, int $at): array => ['name' => $names[$one] ?? 'Someone who left', 'did' => $at === 0 ? 'Prepared it' : 'Agreed'], $batch->hands(), array_keys($batch->hands()))],
            'payments' => $batch->withdrawals->sortBy('id')->map($this->told(...))->values(), 'missing' => $batch->status === 'prepared' ? $this->cashier->missing($batch->way) : [],
            'why' => match (true) {
                $batch->status !== 'prepared' => null, in_array($user->id, $batch->hands(), true) => 'You already had a part in this. Another person must agree.', $batch->withdrawals->contains('user_id', $user->id) => 'One of these payments is for you. Another person must agree.', default => null,
            },
        ]);
    }

    public function agree(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $batch = $this->cashier->agree(Batch::query()->findOrFail($id), $user);

        return back()->with('message', in_array($batch->refresh()->status, ['sending', 'sent'], true) ? ($batch->way === 'bank' ? 'Agreed. Download the bank file now, and pay it at the bank.' : 'Agreed. Stripe sends the money now.') : 'Agreed. This is a large payment, so one more person must agree.');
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

    public function stop(Request $request, int $id): RedirectResponse
    {
        $this->cashier->stop(Batch::query()->findOrFail($id), $this->reason($request));

        return redirect('/admin/payouts')->with('message', 'Taken back. The payments are in the list again.');
    }

    /** The file for the bank of SRE, or the same payments as a table to type by hand. */
    public function file(#[CurrentUser] User $user, Request $request, BankFile $file, Audit $audit, int $id): HttpResponse|StreamedResponse|RedirectResponse
    {
        $batch = Batch::query()->findOrFail($id);
        abort_unless($batch->isAtDesk(), 404);
        $isTable = $request->query('as') === 'table';

        try {
            $words = $isTable ? '' : $file->make($batch);
        } catch (Refused $no) {
            return redirect("/admin/payouts/batches/{$id}")->withErrors(['file' => $no->getMessage()]);
        }

        $batch->increment('files', 1, ['file_at' => now(), 'file_by' => $user->id]);
        $audit->record('payout.file', "batch:{$id}", after: ['kind' => $isTable ? 'table' : 'bank file', 'times' => $batch->files]);
        $rows = fn (): iterable => $batch->withdrawals()->where('status', 'sent')->orderBy('id')->get()->map(fn (Withdrawal $one): array => [$one->number(), $one->to['name'], substr($one->to['bsb'], 0, 3).'-'.substr($one->to['bsb'], 3), "'".$one->to['number'], number_format($one->net / 100, 2, '.', ''), "SRE {$one->number()}"]);

        return $isTable ? Sheet::download("{$batch->number()}-payments.csv", ['Payment', 'Name on the account', 'BSB', 'Account number', 'Dollars', 'Reference'], $rows())
            : response($words, 200, ['Content-Type' => 'text/plain; charset=us-ascii', 'Content-Disposition' => "attachment; filename=\"SRE-{$batch->number()}.aba\"", 'Cache-Control' => 'no-store, private']);
    }

    public function paid(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $receipt = (string) $request->validate(['receipt' => ['required', 'string', 'min:3', 'max:60']], ['receipt.required' => 'Type the receipt number of the bank.', 'receipt.min' => 'Type the whole receipt number.'])['receipt'];
        $this->cashier->paid(Batch::query()->findOrFail($id), $receipt, $user);

        return back()->with('message', 'Paid. Every wallet shows it, and every member gets an email.');
    }

    public function returned(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->cashier->returned(Withdrawal::query()->with('batch')->findOrFail($id), $this->reason($request), $user);

        return back()->with('message', 'The money is in their wallet again, and they read your reason.');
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
        $profile = Profile::query()->with('user')->where('status', 'waiting')->findOrFail($id);
        $registry->decide($profile, (bool) $input['ok'], isset($input['gst']) ? (bool) $input['gst'] : null, $input['reason'] ?? null, $user);
        $profile->status === 'refused' && $this->cashier->sendBack($profile->user_id, (string) $profile->reason);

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
        return ['id' => $one->id, 'number' => $one->number(), 'status' => $one->status, 'label' => $one->label(), 'way' => $one->way, 'people' => $one->people, 'cents' => $one->cents, 'at' => $one->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function told(Withdrawal $one): array
    {
        return ['id' => $one->id, 'way' => $one->way, 'number' => $one->number(), 'name' => $one->user->name ?? 'A closed account', 'email' => $one->user?->email, 'to' => $one->to['name'], 'bankEnd' => mb_substr($one->to['number'], -3), 'abn' => $one->to['abn'], 'gross' => $one->gross, 'gst' => $one->gst_on_top ? $one->gst : 0, 'held' => $one->held, 'net' => $one->net, 'status' => $one->status, 'label' => $one->label(), 'parts' => $one->status === 'cancelled' ? [] : ($this->ledger->madeOf($one->user_id, ["payout:{$one->id}"])["payout:{$one->id}"] ?? []), 'reason' => $one->reason, 'at' => $one->created_at->toIso8601String(), 'signs' => in_array($one->status, ['asked', 'prepared'], true) ? $this->signs->of($one) : []];
    }
}
