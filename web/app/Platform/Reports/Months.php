<?php

declare(strict_types=1);

namespace App\Platform\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/** Counts rows by month, by the clock of Melbourne. */
final class Months
{
    /**
     * @param  Builder  $rows  a query on one table or a join
     * @param  literal-string  $at
     * @param  literal-string  $sum
     * @param  list<string>  $months
     * @param  bool  $isDay  the column holds a day and no time
     * @return array<string, int> every month asked for, also those with nothing
     */
    public static function of(Builder $rows, string $at, array $months, string $sum = 'count(*)', bool $isDay = false): array
    {
        $from = CarbonImmutable::parse("{$months[0]}-01", 'Australia/Melbourne');
        $month = $isDay ? "to_char({$at}, 'YYYY-MM')" : "to_char({$at} at time zone 'Australia/Melbourne', 'YYYY-MM')";
        $found = $rows->where($at, '>=', $isDay ? $from->toDateString() : $from->utc())->selectRaw("{$month} as month, {$sum} as total")->groupBy('month')->pluck('total', 'month');

        return array_combine($months, array_map(fn (string $month): int => (int) round((float) ($found[$month] ?? 0)), $months));
    }
}
