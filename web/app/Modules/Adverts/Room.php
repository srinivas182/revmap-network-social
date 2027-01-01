<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Whether a spot has a place, and from which day. Three businesses share one spot. */
final class Room
{
    /** Two people may ask for the last place at the same moment. Call this inside a transaction. */
    public static function lock(string $postcode, Spot $spot): void
    {
        DB::select('select pg_advisory_xact_lock(?, ?)', [6_001, (int) $postcode * 100 + $spot->value]);
    }

    public static function isFull(string $postcode, Spot $spot, CarbonImmutable $from, CarbonImmutable $to, ?int $except = null): bool
    {
        return self::taken($postcode, $spot)->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->count() >= Spot::SHARED_BY;
    }

    /** @return array{from: CarbonImmutable, sharing: int} the first day with room for this many days, and who else is there then */
    public static function first(string $postcode, Spot $spot, int $days, ?CarbonImmutable $after = null): array
    {
        $from = CarbonImmutable::tomorrow()->max($after ?? CarbonImmutable::tomorrow());
        $others = self::taken($postcode, $spot)->where('ends_on', '>=', $from->toDateString())->get(['starts_on', 'ends_on']);
        // A place opens only on the day after one ends.
        $starts = $others->map(fn (Advert $one): CarbonImmutable => $one->ends_on->addDay())->push($from)->filter(fn (CarbonImmutable $day): bool => $day->gte($from))->sortBy(fn (CarbonImmutable $day): int => $day->getTimestamp());

        foreach ($starts as $day) {
            $end = $day->addDays($days - 1);
            $sharing = $others->filter(fn (Advert $one): bool => $one->starts_on->lte($end) && $one->ends_on->gte($day))->count();

            if ($sharing < Spot::SHARED_BY) {
                return ['from' => $day, 'sharing' => $sharing];
            }
        }

        return ['from' => $from, 'sharing' => 0];
    }

    /** @return Builder<Advert> */
    private static function taken(string $postcode, Spot $spot): Builder
    {
        return Advert::query()->where(['postcode' => $postcode, 'spot' => $spot->value])->where(fn (Builder $any) => $any->whereIn('status', ['live', 'waiting'])->orWhere(fn (Builder $held) => $held->where('status', 'unpaid')->where('held_until', '>', now())));
    }
}
