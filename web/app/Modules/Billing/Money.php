<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Support\Facades\DB;

/** Totals by month, in Australian time and in cents. A refund counts in the month it was given. */
final class Money
{
    /** @return list<array{at: string, total: int, listing: int, credits: int, advert: int, seen: int}> oldest first */
    public static function months(int $count): array
    {
        $start = Product::today()->startOfMonth()->subMonths($count - 1);
        $in = Bill::query()->toBase()->where('status', 'paid')->where('paid_at', '>=', $start->subDay())->selectRaw("to_char(paid_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, kind, sum(total) as total")->groupBy('month', 'kind')->get();
        $out = DB::table('refunds')->join('bills', 'bills.id', '=', 'bill_id')->where('refunds.status', '<>', 'failed')->where('refunds.created_at', '>=', $start->subDay())->selectRaw("to_char(refunds.created_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, kind, -sum(amount) as total")->groupBy('month', 'kind')->get();
        $all = $in->concat($out);

        return array_map(function (int $ahead) use ($start, $all): array {
            $at = $start->addMonths($ahead)->format('Y-m');
            $sum = fn (?string $kind): int => (int) $all->where('month', $at)->when($kind !== null, fn ($rows) => $rows->where('kind', $kind))->sum('total');

            return ['at' => $at, 'total' => $sum(null), 'listing' => $sum('listing') + $sum('offers'), 'credits' => $sum('credits'), 'advert' => $sum('advert'), 'seen' => $sum('boost') + $sum('featured') + $sum('early')];
        }, range(0, $count - 1));
    }
}
