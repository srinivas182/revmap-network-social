<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Leads\Contracts\LeadFacts;
use Illuminate\Database\Eloquent\Collection;

/** What an advertiser paid, and what came back. Only real numbers: a job counts when the advertiser says it is won. */
final class Results
{
    public function __construct(private readonly LeadFacts $leads) {}

    /**
     * @param  Collection<int, Advert>  $adverts
     * @return array{total: array<string, int>, byAdvert: array<int, array{leads: int, won: int, value: int, used: int}>, weeks: list<array{at: string, total: int}>}
     */
    public function of(Collection $adverts): array
    {
        $shown = $adverts->filter(fn (Advert $one): bool => $one->status === 'live');
        $ids = array_values($adverts->modelKeys());
        $facts = $this->leads->ofAdverts($ids);
        $weeks = $this->leads->weeks($ids, 8);
        $byAdvert = $adverts->mapWithKeys(fn (Advert $one): array => [$one->id => ['leads' => $facts[$one->id]['leads'] ?? 0, 'won' => $facts[$one->id]['won'] ?? 0, 'value' => $facts[$one->id]['value'] ?? 0, 'used' => $shown->contains($one) ? self::used($one) : 0]])->all();

        return [
            'total' => ['paid' => (int) $shown->sum('paid'), 'used' => array_sum(array_column($byAdvert, 'used')), 'leads' => array_sum(array_column($byAdvert, 'leads')), 'won' => array_sum(array_column($byAdvert, 'won')), 'value' => array_sum(array_column($byAdvert, 'value')), 'answered' => array_sum(array_column($facts, 'answered'))],
            'byAdvert' => $byAdvert,
            'weeks' => array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => $weeks[$week] ?? 0], range(7, 0)),
        ];
    }

    /** A year paid today did not cost a year's money yet. Only the days that passed count, in cents. */
    public static function used(Advert $one): int
    {
        $all = (int) $one->starts_on->diffInDays($one->ends_on) + 1;
        $gone = $one->starts_on->isFuture() ? 0 : min($all, (int) $one->starts_on->diffInDays(today()) + 1);

        return (int) round((int) $one->paid * $gone / max(1, $all));
    }
}
