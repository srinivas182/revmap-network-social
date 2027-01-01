<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use Illuminate\Support\Facades\DB;

/** Money that came in, without GST and after refunds. */
final class BillingFigures implements ProvidesFigures
{
    private const KINDS = ['listing' => 'Listing packages', 'advert' => 'Adverts', 'credits' => 'AI credits', 'boost' => 'Boost', 'featured' => 'Featured', 'early' => 'Early Access', 'offers' => 'Offer plans', 'stay' => 'Stays'];

    public function figures(array $months): array
    {
        $lines = [];
        $total = array_fill_keys($months, 0);

        foreach (self::KINDS as $kind => $label) {
            $in = Months::of(DB::table('bills')->where(['status' => 'paid', 'kind' => $kind]), 'paid_at', $months, 'sum(total - gst)');
            $out = Months::of(DB::table('refunds')->join('bills', 'bills.id', '=', 'bill_id')->where('bills.kind', $kind)->where('refunds.status', '<>', 'failed'), 'refunds.created_at', $months, 'sum(refunds.amount - refunds.gst)');
            $net = array_combine($months, array_map(fn (string $month): int => $in[$month] - $out[$month], $months));

            if (array_filter($net) !== []) {
                $lines[] = new Figure('Income', $label, $net, 'Paid invoices without GST, after refunds', 'cents', href: '/admin/money');
            }

            foreach ($months as $month) {
                $total[$month] += $net[$month];
            }
        }

        return [...$lines, new Figure('Income', 'All income', $total, 'Paid invoices without GST, after refunds', 'cents', href: '/admin/money', isTotal: true)];
    }

    public function checks(): array
    {
        return [];
    }
}
