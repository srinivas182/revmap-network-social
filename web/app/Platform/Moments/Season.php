<?php

declare(strict_types=1);

namespace App\Platform\Moments;

use Carbon\CarbonImmutable;

/** The three days in a year when everyone gets a greeting. */
final class Season
{
    public static function on(CarbonImmutable $day): ?string
    {
        return match (true) {
            $day->format('md') === '0101' => 'Happy New Year', $day->format('md') === '1224' => 'Merry Christmas', $day->format('nd') === self::easter($day->year) => 'Happy Easter', default => null,
        };
    }

    /** Easter Sunday, as month and day such as 405. The usual sum of the church calendar. */
    private static function easter(int $year): string
    {
        [$a, $b, $c] = [$year % 19, intdiv($year, 100), $year % 100];
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $sum = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return intdiv($sum, 31).sprintf('%02d', $sum % 31 + 1);
    }
}
