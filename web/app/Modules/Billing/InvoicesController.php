<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every invoice, on a page of its own for each kind, as HQ knows it from before. */
final readonly class InvoicesController
{
    /** What each page is called, and what it says. */
    public const KINDS = [
        'all' => ['All invoices', 'Every invoice of SRE, the newest first.'],
        'subscription' => ['Subscription invoices', 'What agents and agencies pay by the month or by the year.'],
        'stay' => ['Stays invoices', 'What owners of holiday homes pay by the month, and for a better place.'],
        'property' => ['Property invoices', 'Packages, offers and extra places that an agent or agency paid for a home.'],
        'seller' => ['Seller Paid invoices', 'Packages that a seller paid, and then gives to an agent.'],
        'early' => ['Early Access invoices', 'What members pay to see homes first.'],
        'referral' => ['Referral invoices', 'What agents pay for a seller or a tenant who was sent to them.'],
        'other' => ['Adverts and credits', 'Local adverts and AI credits.'],
    ];

    private const STATES = ['all' => 'All', 'paid' => 'Paid', 'pending' => 'Pending', 'late' => 'Overdue', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];

    public function index(Request $request, Coming $coming): Response
    {
        [$kind, $state, $search] = self::asked($request);
        $page = self::state(self::search(self::of($kind), $search), $state)->with(['payer', 'user:id,name,email', 'lines', 'refunds'])->latest('id')->paginate(in_array($request->integer('show'), [10, 25, 100], true) ? $request->integer('show') : 25)->withQueryString();
        $sum = self::of($kind)->toBase()->selectRaw("count(*) as total, coalesce(sum(total) filter (where status = 'paid'), 0) - coalesce(sum(refunded), 0) as paid, coalesce(sum(total) filter (where status in ('open', 'moving')), 0) as open, count(*) filter (where status in ('open', 'moving')) as open_count, coalesce(sum(total) filter (where status = 'late'), 0) as late, count(*) filter (where status = 'late') as late_count")->first();

        return Inertia::render('billing/invoices', [
            'coming' => in_array($kind, ['all', 'property'], true) && in_array($state, ['all', 'pending'], true) ? $coming->all($search) : [], 'kind' => $kind, 'title' => self::KINDS[$kind][0], 'words' => self::KINDS[$kind][1], 'kinds' => array_map(fn (array $one): string => $one[0], self::KINDS), 'state' => $state, 'states' => self::STATES, 'search' => $search,
            'sums' => array_map(intval(...), (array) $sum), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(), 'show' => $page->perPage(),
            'bills' => array_map(fn (Bill $one): array => [...BillingController::card($one), 'order' => $one->id, 'who' => $one->user->name ?? $one->payer->name, 'email' => $one->user->email ?? $one->payer->email, 'payer' => $one->payer->name, 'kind' => $one->kind->label(), 'paidAt' => $one->paid_at?->toIso8601String(), 'back' => $one->refunds->map(fn (Refund $back): array => ['id' => $back->id, 'number' => $back->number, 'cents' => $back->amount, 'at' => $back->created_at->toIso8601String(), 'why' => $back->reason, 'status' => $back->status])->all(), 'left' => in_array($one->status, Bill::OWED, true) ? $one->total : 0], $page->items()),
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        [$kind, $state, $search] = self::asked($request);
        $bills = self::state(self::search(self::of($kind), $search), $state)->with(['payer', 'user:id,name,email', 'lines', 'refunds']);

        return response()->streamDownload(function () use ($bills): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            // A name that starts like a formula must stay a name in Excel.
            $safe = fn (?string $text): string => preg_match('/^[=+\-@\t]/', (string) $text) === 1 ? "'{$text}" : (string) $text;
            fputcsv($out, ['Invoice', 'Order', 'Date', 'Kind', 'Member', 'Email', 'Paid by', 'For', 'Total', 'GST', 'Given back', 'Status', 'Due', 'Paid on', 'Paid with'], escape: '');

            foreach ($bills->lazyById(200) as $one) {
                fputcsv($out, [$one->number, $one->id, $one->issued_on?->toDateString(), $one->kind->label(), $safe($one->user->name ?? ''), $safe($one->user->email ?? $one->payer->email), $safe($one->payer->name), $safe($one->words()), $one->total / 100, $one->gst / 100, $one->refunded / 100, $one->status, $one->due_on?->toDateString(), $one->paid_at?->setTimezone('Australia/Melbourne')->toDateString(), $safe($one->paid_with)], escape: '');

                foreach ($one->refunds as $back) {
                    fputcsv($out, [$back->number ?? $one->number, $one->id, $back->created_at->setTimezone('Australia/Melbourne')->toDateString(), 'Refund', $safe($one->user->name ?? ''), $safe($one->user->email ?? $one->payer->email), $safe($one->payer->name), $safe($back->reason), -$back->amount / 100, -$back->gst / 100, '', $back->status, '', '', $safe($one->paid_with)], escape: '');
                }
            }

            fclose($out);
        }, "sre-{$kind}-invoices.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{string, string, string} */
    private static function asked(Request $request): array
    {
        $kind = (string) $request->query('kind');
        $state = (string) $request->query('state');

        return [array_key_exists($kind, self::KINDS) ? $kind : 'all', array_key_exists($state, self::STATES) ? $state : 'all', trim((string) $request->string('search')->limit(80, ''))];
    }

    /** @return Builder<Bill> */
    private static function of(string $kind): Builder
    {
        $all = Bill::query()->whereNotNull('number');
        $sellers = Prepaid::query()->select('bill_id');

        return match ($kind) {
            'subscription' => $all->where('kind', Kind::Member->value), 'stay' => $all->where('kind', Kind::Stay->value), 'early' => $all->where('kind', Kind::Early->value), 'referral' => $all->where('kind', Kind::Referral->value), 'other' => $all->whereIn('kind', [Kind::Advert->value, Kind::Credits->value]),
            'seller' => $all->where('kind', Kind::Listing->value)->whereIn('id', $sellers), 'property' => $all->whereIn('kind', [Kind::Listing->value, Kind::Offers->value, Kind::Boost->value, Kind::Featured->value])->whereNotIn('id', $sellers), default => $all,
        };
    }

    /**
     * @param  Builder<Bill>  $all
     * @return Builder<Bill>
     */
    private static function search(Builder $all, string $search): Builder
    {
        if ($search === '') {
            return $all;
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return $all->where(fn (Builder $any) => $any->whereLike('number', $like)->when(ctype_digit($search) && strlen($search) < 10, fn (Builder $query) => $query->orWhere('id', (int) $search))
            ->orWhereHas('payer', fn ($payer) => $payer->whereLike('name', $like)->orWhereLike('email', $like))->orWhereHas('user', fn ($user) => $user->whereLike('name', $like)->orWhereLike('email', $like))->orWhereHas('lines', fn ($line) => $line->whereLike('words', $like)));
    }

    /**
     * @param  Builder<Bill>  $all
     * @return Builder<Bill>
     */
    private static function state(Builder $all, string $state): Builder
    {
        return match ($state) {
            'paid' => $all->where('status', 'paid'), 'pending' => $all->whereIn('status', ['open', 'moving', 'lender']), 'late' => $all->where('status', 'late'), 'cancelled' => $all->where('status', 'cancelled'), 'refunded' => $all->where('refunded', '>', 0), default => $all,
        };
    }
}
