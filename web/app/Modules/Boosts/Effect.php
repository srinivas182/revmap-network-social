<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Search\Contracts\SearchEngine;
use App\Modules\Search\Contracts\TopPlaces;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Before and after, from what we counted. When it did not help, this says so. */
final readonly class Effect
{
    /** Days before that count. */
    private const BEFORE = 14;

    public function __construct(private HomeViews $views, private LeadFacts $leads, private SearchEngine $engine, private TopPlaces $places, private Settings $settings) {}

    /** @return array{place: int|null, of: int|null, people: float, asks: float, days: int} */
    public function before(int $listingId, ?CarbonImmutable $since): array
    {
        // Full days only, and only days that people could see it.
        $days = max(1, min(self::BEFORE, $since === null ? self::BEFORE : (int) $since->startOfDay()->diffInDays(today())));
        $average = fn (array $found): float => round(array_sum(array_slice(array_values($found), -$days - 1, $days)) / $days, 1);
        $rank = $this->engine->place($listingId, $this->places->boosted(), $this->places->most());

        return ['place' => $rank['place'] ?? null, 'of' => $rank['of'] ?? null, 'people' => $average($this->views->days($listingId, $days + 1)), 'asks' => $average($this->leads->days($listingId, $days + 1)), 'days' => $days];
    }

    /** Writes down where the home stands today, once. */
    public function mark(int $listingId): void
    {
        $rank = $this->engine->place($listingId, $this->places->boosted(), $this->places->most());
        $rank === null || DB::statement('insert into home_ranks (listing_id, day, place, "of") values (?, ?, ?, ?) on conflict (listing_id, day) do update set place = least(home_ranks.place, excluded.place), "of" = excluded."of"', [$listingId, today()->toDateString(), $rank['place'], $rank['of']]);
    }

    /** @return array{people: float|null, asks: float|null, days: int, place: int|null, of: int|null, shown: int, verdict: string, words: string} */
    public function of(Boost $boost): array
    {
        $end = $boost->ends_at->min(now());
        $days = max(0, (int) $boost->starts_at->startOfDay()->addDay()->diffInDays($end->startOfDay()));
        $rank = DB::table('home_ranks')->where('listing_id', $boost->listing_id)->whereBetween('day', [$boost->starts_at->toDateString(), $end->toDateString()])->orderByDesc('day')->first();
        $shown = (int) DB::table('boost_shows')->where('boost_id', $boost->id)->sum('shown');
        $people = $days === 0 ? null : $this->average($this->views->days($boost->listing_id, $this->reach($boost)), $boost, $end);
        $asks = $days === 0 ? null : $this->average($this->leads->days($boost->listing_id, $this->reach($boost)), $boost, $end);
        $was = $boost->before['people'];
        // One or two people more is chance, so a small rise does not count as help.
        $more = $people === null || $was <= 0.0 ? 0 : (int) round(($people - $was) * 100 / $was);
        [$verdict, $words] = match (true) {
            $people === null && ! $boost->isLive() && $boost->starts_at->isPast() => ['wait', 'It stopped before one full day was over, so there is nothing to compare.'],
            $people === null => ['wait', 'The first full day is not over yet. Look again tomorrow.'],
            $was <= 0.0 && $people > 0 => ['more', "{$this->number($people)} people a day looked. Before, almost nobody did."],
            $was > 0.0 && $more >= (int) $this->settings->get('boosts.helped') => ['more', "{$this->number($people)} people a day looked. Before it was {$this->number($was)}, so that is {$more}% more."],
            $was > 0.0 && $more > -(int) $this->settings->get('boosts.helped') => ['less', "{$this->number($people)} people a day looked, and before it was {$this->number($was)}. That is about the same, so it did not help."],
            default => ['less', "{$this->number($people)} people a day looked, and before it was {$this->number($was)}. It did not bring more people."],
        };

        return ['people' => $people, 'asks' => $asks, 'days' => $days, 'place' => $rank === null ? null : (int) $rank->place, 'of' => $rank === null ? null : (int) $rank->of, 'shown' => $shown, 'verdict' => $verdict, 'words' => $words];
    }

    /** @return list<array{at: string, people: int, asks: int, place: int|null, on: bool}> from the days before to the end */
    public function days(Boost $boost): array
    {
        $from = $boost->starts_at->startOfDay()->subDays(min(self::BEFORE, $boost->before['days']));
        $to = $boost->ends_at->min(now())->toDateString();
        $asks = $this->leads->days($boost->listing_id, $this->reach($boost));
        $ranks = DB::table('home_ranks')->where('listing_id', $boost->listing_id)->pluck('place', 'day');
        $rows = [];

        foreach ($this->views->days($boost->listing_id, $this->reach($boost)) as $day => $people) {
            if ($day >= $from->toDateString() && $day <= $to) {
                $rows[] = ['at' => $day, 'people' => $people, 'asks' => $asks[$day] ?? 0, 'place' => isset($ranks[$day]) ? (int) $ranks[$day] : null, 'on' => $day >= $boost->starts_at->toDateString()];
            }
        }

        return $rows;
    }

    private function reach(Boost $boost): int
    {
        return (int) $boost->starts_at->startOfDay()->diffInDays(today()) + self::BEFORE + 1;
    }

    /** @param array<string, int> $days */
    private function average(array $days, Boost $boost, CarbonImmutable $end): float
    {
        // The day it started and the day it ends are not whole days.
        $whole = array_filter($days, fn (string $day): bool => $day > $boost->starts_at->toDateString() && $day < $end->toDateString(), ARRAY_FILTER_USE_KEY);

        return round(array_sum($whole) / max(1, count($whole)), 1);
    }

    private function number(float $value): string
    {
        return number_format($value, fmod($value, 1.0) === 0.0 || $value >= 100 ? 0 : 1);
    }
}
