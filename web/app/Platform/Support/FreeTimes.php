<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Carbon\CarbonImmutable;

/** The free starts in someone's week, by the clock where they are. */
final class FreeTimes
{
    /**
     * @param  array<int|string, array{string, string}>  $days  ISO day of the week => from, to
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $busy
     * @param  int  $ahead  how many days after today
     * @return list<CarbonImmutable>
     */
    public static function of(array $days, int $minutes, CarbonImmutable $soonest, int $ahead, string $zone, array $busy): array
    {
        $free = [];

        for ($more = 0; $more <= $ahead; $more++) {
            $day = CarbonImmutable::now($zone)->startOfDay()->addDays($more);
            $hours = $days[$day->isoWeekday()] ?? null;

            if ($hours === null) {
                continue;
            }

            $last = $day->setTimeFromTimeString($hours[1])->subMinutes($minutes);

            for ($at = $day->setTimeFromTimeString($hours[0]); $at->lte($last); $at = $at->addMinutes($minutes)) {
                $end = $at->addMinutes($minutes);
                $taken = array_filter($busy, fn (array $one): bool => $one[0]->lt($end) && $one[1]->gt($at));
                $at->gte($soonest) && $taken === [] && $free[] = $at->utc();
            }
        }

        return $free;
    }
}
