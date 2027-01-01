<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Which nights of a stay are taken. A night has the date on which it starts, so a guest can arrive on the day another one leaves. */
final class Nights
{
    /** As far as guests can look ahead. */
    public const AHEAD = 400;

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now('Australia/Sydney')->toDateString(), 'UTC');
    }

    public function isFree(Stay $stay, CarbonImmutable $arrive, CarbonImmutable $leave): bool
    {
        return ! Block::query()->where('stay_id', $stay->id)->where('starts', '<', $leave->toDateString())->where('ends', '>', $arrive->toDateString())->exists();
    }

    /**
     * Only the stays that are free on all these nights.
     *
     * @param  Builder<Stay>  $stays
     * @return Builder<Stay>
     */
    public function freeOnly(Builder $stays, CarbonImmutable $arrive, CarbonImmutable $leave): Builder
    {
        return $stays->whereNotExists(fn ($query) => $query->selectRaw('1')->from('stay_blocks')->whereColumn('stay_blocks.stay_id', 'stays.id')->where('starts', '<', $leave->toDateString())->where('ends', '>', $arrive->toDateString()));
    }

    /** @return list<string> every taken night from this day on */
    public function taken(Stay $stay, ?CarbonImmutable $from = null, int $days = self::AHEAD): array
    {
        $from ??= self::today();
        $until = $from->addDays($days);

        return array_keys($this->spread(Block::query()->where('stay_id', $stay->id)->where('ends', '>', $from->toDateString())->where('starts', '<', $until->toDateString())->orderBy('starts')->get()->all(), $from, $until));
    }

    /**
     * For one or many stays at once: each taken night, and the calendar it comes from. Null is a night the owner closed here.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, string|null>>
     */
    public function table(array $ids, CarbonImmutable $from, int $days): array
    {
        $until = $from->addDays($days);
        $names = Calendar::query()->whereIn('stay_id', $ids)->pluck('name', 'id')->all();
        $blocks = Block::query()->whereIn('stay_id', $ids)->where('ends', '>', $from->toDateString())->where('starts', '<', $until->toDateString())->orderByRaw('calendar_id is not null')->get()->groupBy('stay_id');
        $table = [];

        foreach ($ids as $id) {
            $table[$id] = array_map(fn (?int $calendar): ?string => $calendar === null ? null : ($names[$calendar] ?? 'A guest'), $this->spread(array_values(($blocks->get($id) ?? collect())->all()), $from, $until));
        }

        return $table;
    }

    /**
     * The owner closes nights or opens them again. Nights from another calendar stay as that calendar says.
     */
    public function change(Stay $stay, CarbonImmutable $first, CarbonImmutable $leave, bool $open): void
    {
        DB::transaction(function () use ($stay, $first, $leave, $open): void {
            Stay::query()->whereKey($stay->id)->lockForUpdate()->value('id');
            $own = Block::query()->where('stay_id', $stay->id)->whereNull('calendar_id')->whereNull('trip_id')->where('starts', '<=', $leave->toDateString())->where('ends', '>=', $first->toDateString())->orderBy('starts')->get();
            $spans = [];

            foreach ($own as $one) {
                $one->starts->lessThan($first) && $spans[] = [$one->starts, $one->ends->min($first)];
                $one->ends->greaterThan($leave) && $spans[] = [$one->starts->max($leave), $one->ends];
                $one->delete();
            }

            $open || $spans[] = [$first, $leave];
            usort($spans, fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $joined = [];

            foreach ($spans as [$starts, $ends]) {
                $last = array_key_last($joined);

                if ($last !== null && $joined[$last][1]->greaterThanOrEqualTo($starts)) {
                    $joined[$last][1] = $joined[$last][1]->max($ends);
                } else {
                    $joined[] = [$starts, $ends];
                }
            }

            foreach ($joined as [$starts, $ends]) {
                Block::query()->create(['stay_id' => $stay->id, 'starts' => $starts->toDateString(), 'ends' => $ends->toDateString()]);
            }
        });
    }

    /**
     * The next free weekends, from Friday to Sunday, or longer where the owner lets it only longer.
     *
     * @return list<array{arrive: string, leave: string, nights: int, total: int}>
     */
    public function weekends(Stay $stay, int $most = 4): array
    {
        $nights = max(2, $stay->min_nights);
        $price = $nights > 7 ? null : Price::whole($stay, $nights);

        if ($price === null) {
            return [];
        }

        $taken = array_flip($this->taken($stay));
        $friday = self::today()->addDay();
        $friday = $friday->isFriday() ? $friday : $friday->next(CarbonImmutable::FRIDAY);
        $found = [];

        for ($week = 0; $week < 26 && count($found) < $most; $week++, $friday = $friday->addWeek()) {
            $isFree = true;

            for ($night = 0; $night < $nights; $night++) {
                $isFree = $isFree && ! isset($taken[$friday->addDays($night)->toDateString()]);
            }

            $isFree && $found[] = ['arrive' => $friday->toDateString(), 'leave' => $friday->addDays($nights)->toDateString(), 'nights' => $nights, 'total' => $price['total']];
        }

        return $found;
    }

    /**
     * @param  array<int, Block>  $blocks
     * @return array<string, int|null> night => calendar
     */
    private function spread(array $blocks, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $nights = [];

        foreach ($blocks as $one) {
            for ($day = $one->starts->max($from); $day->lessThan($one->ends) && $day->lessThan($until); $day = $day->addDay()) {
                $nights[$day->toDateString()] ??= $one->trip_id !== null ? 0 : $one->calendar_id;
            }
        }

        ksort($nights);

        return $nights;
    }
}
