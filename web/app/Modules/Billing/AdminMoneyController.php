<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\SecondPerson;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin: money in, invoices and refunds. */
final class AdminMoneyController
{
    private const SHOW = ['all' => 'All', 'paid' => 'Paid', 'owed' => 'To pay', 'late' => 'Overdue', 'refunded' => 'Refunded', 'refund-failed' => 'Refund failed', 'disputed' => 'Disputed'];

    public function index(Request $request, AgencyDirectory $directory, DayRate $rate, HomesToPublish $homes, Settlement $settlement): Response
    {
        $show = array_key_exists((string) $request->string('show'), self::SHOW) ? (string) $request->string('show') : 'all';
        $search = trim((string) $request->string('search')->limit(80, ''));
        $page = $this->bills($show, $search)->cursorPaginate(30)->withQueryString();
        $months = Money::months(12);
        $sum = Bill::query()->toBase()->selectRaw("coalesce(sum(total) filter (where status in ('open', 'moving')), 0) as owed, count(*) filter (where status in ('open', 'moving')) as owed_count, coalesce(sum(total) filter (where status = 'late'), 0) as late, count(*) filter (where status = 'late') as late_count")->first();
        $next = FeePart::query()->where('status', 'waiting')->where('due_on', '<=', Product::today()->addDays(30));

        return Inertia::render('billing/admin-money', [
            'asks' => RefundAsk::query()->with(['bill.payer', 'bill.lines', 'bill.refunds', 'user:id,name'])->where('status', 'waiting')->orderBy('id')->limit(50)->get()->map(fn (RefundAsk $one): array => ['id' => $one->id, 'words' => $one->words, 'who' => $one->user?->name, 'at' => $one->created_at->toIso8601String(), 'bill' => [...BillingController::card($one->bill), 'payer' => $one->bill->payer->name, 'problem' => $one->bill->problem, 'xero' => null, 'mayRefund' => $one->bill->status === 'paid' && $one->bill->intent !== null && $one->bill->total > $one->bill->refunded, 'refundProblem' => null]]),
            'agencies' => $directory->approved(), 'monthly' => Payer::query()->whereNotNull('monthly_limit')->whereNotNull('agency_id')->orderBy('name')->get()->map(fn (Payer $one): array => ['id' => $one->agency_id, 'name' => $one->name, 'limit' => $one->monthly_limit, 'used' => $one->open()]),
            'settlement' => $settlement->work(), 'byDay' => $rate->list($homes), 'isTest' => self::isTest(),
            'show' => $show, 'search' => $search, 'shows' => self::SHOW, 'months' => $months, 'owed' => (int) ($sum->owed ?? 0), 'owedCount' => (int) ($sum->owed_count ?? 0), 'late' => (int) ($sum->late ?? 0), 'lateCount' => (int) ($sum->late_count ?? 0), 'coming' => (int) $next->sum('amount'),
            'packages' => BillLine::query()->join('bills', 'bills.id', '=', 'bill_id')->join('products', 'products.id', '=', 'product_id')->where('bills.status', 'paid')->where('paid_at', '>=', now()->subDays(90))->whereNotNull('full_amount')->selectRaw('products.name as label, count(*) as value')->groupBy('products.name')->orderByDesc('value')->limit(8)->toBase()->get(),
            'bills' => array_map(fn (Bill $one): array => [...BillingController::card($one), 'payer' => $one->payer->name, 'problem' => $one->problem, 'xero' => $one->xero_problem, 'mayRefund' => $one->status === 'paid' && $one->intent !== null && $one->total > $one->refunded, 'refundProblem' => $one->refunds->firstWhere('status', 'failed')?->problem], $page->items()),
            'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
        ]);
    }

    private static function isTest(): bool
    {
        return in_array(config('app.env'), ['staging', 'local', 'testing'], true);
    }

    public function ahead(Request $request, DayRate $rate, Audit $audit, int $id): RedirectResponse
    {
        abort_unless(self::isTest(), 404);
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:365']])['days'];
        $plan = FeePlan::query()->findOrFail($id);

        if ($plan->status !== 'running') {
            return back()->with('message', 'This package has ended, because the home is sold or taken off. The days do not go on.');
        }

        $rate->ahead($plan, $days);
        $audit->record('package.test-days', "listing:{$plan->listing_id}", after: ['days' => $days]);

        return back()->with('message', $days === 1 ? 'One day later.' : "{$days} days later.");
    }

    public function refund(#[CurrentUser] User $user, Request $request, GiveRefund $give, SecondPerson $second, Settings $settings, int $id): RedirectResponse
    {
        $input = $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'], 'reason' => ['required', 'string', 'min:3', 'max:300'], 'stop' => ['required', 'boolean']]);
        $bill = Bill::query()->with('payer')->findOrFail($id);
        $amount = (int) round((float) $input['amount'] * 100);

        if ($bill->status !== 'paid' || $bill->intent === null || $amount > $bill->total - $bill->refunded) {
            throw ValidationException::withMessages(['amount' => 'The most you can give back is '.Bill::money(max(0, $bill->status === 'paid' && $bill->intent !== null ? $bill->total - $bill->refunded : 0)).'.']);
        }

        $data = ['bill' => $id, 'amount' => $amount, 'reason' => $input['reason'], 'stop' => (bool) $input['stop']];
        // Many small refunds of one bill count as one.
        $isLarge = $bill->refunded + $amount >= 100 * (int) $settings->get('billing.second-person-from');

        if ($isLarge && $second->isNeeded($user, StaffArea::Money)) {
            $second->ask($user, StaffArea::Money, 'billing.refund', $data, 'Send '.Bill::money($amount)." back to {$bill->payer->name}", "Invoice {$bill->number}, ".Str::limit($bill->words(), 200).'. '.Bill::money($bill->total).' was paid.', $input['reason']);

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        return back()->with('message', $give->apply($data, $user));
    }

    /** No, with a reason that the customer reads. */
    public function refuse(#[CurrentUser] User $user, Request $request, Messenger $messenger, Audit $audit, int $id): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];

        $ask = DB::transaction(function () use ($id, $reason, $user, $audit): RefundAsk {
            $ask = RefundAsk::query()->with(['bill.payer', 'user'])->where('status', 'waiting')->lockForUpdate()->whereKey($id)->firstOrFail();
            $ask->update(['status' => 'refused', 'answer' => $reason, 'decided_by' => $user->id, 'decided_at' => now()]);
            $audit->record('bill.refund-refused', "bill:{$ask->bill_id}", after: ['number' => $ask->bill->number], reason: $reason);

            return $ask;
        });

        $messenger->canEmail() && $messenger->email($ask->user->email ?? $ask->bill->payer->email, new Letter("About your refund for {$ask->bill->number}", 'We cannot give this refund', $ask->user?->firstName() ?? 'there', [$reason, 'This does not take away your rights under Australian Consumer Law.'], button: 'See the invoice', link: url("/billing/{$ask->bill_id}"), note: 'Do you think this is not right? Answer this email.', key: 'billing.no-refund'));

        return back()->with('message', 'We told them why.');
    }

    /** SRE decides who may publish now and pay once a month, and up to how much. */
    public function monthly(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory, SetMonthly $set, SecondPerson $second): RedirectResponse
    {
        $input = $request->validate(['agency' => ['required', 'integer', Rule::in(array_keys($directory->approved()))], 'limit' => ['nullable', 'integer', 'min:100', 'max:1000000']]);
        $limit = isset($input['limit']) ? (int) $input['limit'] * 100 : null;
        $data = ['agency' => (int) $input['agency'], 'limit' => $limit];
        $before = Payer::query()->where('agency_id', $input['agency'])->value('monthly_limit');

        // Less credit is never a risk, so that is done at once.
        if ($limit !== null && $limit > (int) $before && $second->isNeeded($user, StaffArea::Money)) {
            $name = $directory->approved()[(int) $input['agency']];
            $second->ask($user, StaffArea::Money, 'billing.monthly', $data, "One bill a month for {$name}, up to ".Bill::money($limit), $before === null ? 'Now they pay for each home at once. Their homes go live before they pay, so this is what SRE can lose.' : 'Now up to '.Bill::money((int) $before).'.', 'More credit');

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        return back()->with('message', $set->apply($data, $user));
    }

    public function paper(Request $request, Paper $paper, int $id): HttpResponse
    {
        return $paper->bill(Bill::query()->with(['lines', 'refunds', 'payer'])->whereNotNull('number')->findOrFail($id), $request->filled('refund') ? (string) $request->string('refund')->limit(30, '') : null);
    }

    /** For the accountant. */
    public function download(Request $request): StreamedResponse
    {
        $input = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return response()->streamDownload(function () use ($input): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['Date', 'Number', 'Kind', 'Customer', 'ABN', 'For', 'Total', 'GST', 'Status', 'Paid on', 'Paid with'], escape: '');
            // A name that starts like a formula must stay a name in Excel.
            $safe = fn (?string $text): string => preg_match('/^[=+\-@\t]/', (string) $text) === 1 ? "'{$text}" : (string) $text;

            foreach (Bill::query()->with(['lines', 'payer'])->whereNotNull('number')->whereBetween('issued_on', [$input['from'], $input['to']])->lazyById(200) as $bill) {
                fputcsv($out, [$bill->issued_on?->toDateString(), $bill->number, 'Invoice', $safe($bill->buyer['name'] ?? $bill->payer->name), $bill->buyer['abn'] ?? '', $safe($bill->words()), $bill->total / 100, $bill->gst / 100, $bill->status, $bill->paid_at?->setTimezone('Australia/Melbourne')->toDateString(), $safe($bill->paid_with)], escape: '');
            }

            foreach (Refund::query()->with('bill.payer')->where('status', '<>', 'failed')->whereBetween('created_at', [CarbonImmutable::parse($input['from'], 'Australia/Melbourne')->utc(), CarbonImmutable::parse($input['to'], 'Australia/Melbourne')->endOfDay()->utc()])->lazyById(200) as $refund) {
                fputcsv($out, [$refund->created_at->setTimezone('Australia/Melbourne')->toDateString(), $refund->number, 'Refund', $safe($refund->bill->payer->name), $refund->bill->buyer['abn'] ?? '', $safe("{$refund->bill->number}: {$refund->reason}"), -$refund->amount / 100, -$refund->gst / 100, $refund->status, '', ''], escape: '');
            }

            fclose($out);
        }, "sre-invoices-{$input['from']}-to-{$input['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return Builder<Bill> */
    private function bills(string $show, string $search): Builder
    {
        return Bill::query()->with(['lines', 'payer', 'refunds'])->whereNotNull('number')->when($search !== '', function (Builder $query) use ($search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($any) => $any->whereLike('number', $like)->orWhereHas('payer', fn ($payer) => $payer->whereLike('name', $like)->orWhereLike('email', $like))->orWhereHas('lines', fn ($line) => $line->whereLike('words', $like)));
        })->where(fn (Builder $query) => match ($show) {
            'paid' => $query->where('status', 'paid'), 'owed' => $query->whereIn('status', ['open', 'moving']), 'late' => $query->where('status', 'late'), 'refunded' => $query->where('refunded', '>', 0),
            'refund-failed' => $query->whereHas('refunds', fn ($refund) => $refund->where('status', 'failed')), 'disputed' => $query->where('problem', 'disputed'), default => $query,
        })->latest('id');
    }
}
