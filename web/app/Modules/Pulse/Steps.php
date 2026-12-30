<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Pulse\Contracts\HomeSteps;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class Steps implements HomeSteps
{
    /** What the report of a step counts, from least to most. */
    private const SHOWS = ['view' => 'Opened the home', 'allphotos' => 'Saw all photos', 'asked' => 'Asked a question', 'visit' => 'Booked a visit', 'offerstart' => 'Started an offer', 'offer' => 'Made an offer'];

    public function __construct(private LeadFacts $leads) {}

    public function between(int $listingId, CarbonImmutable $from, CarbonImmutable $to, string $zone): array
    {
        // Counted by the hour, in the time of the home.
        $first = $from->setTimezone($zone)->startOfHour()->format('Y-m-d H:i');
        // The hour in which the next step starts belongs to that step.
        $last = $to->setTimezone($zone)->startOfHour()->format('Y-m-d H:i');
        $rows = DB::table('home_pulses')->where('listing_id', $listingId)->whereIn('kind', array_keys(self::SHOWS))->whereRaw("(day + hour * interval '1 hour') >= ?::timestamp and (day + hour * interval '1 hour') < ?::timestamp", [$first, $last])->get(['user_id', 'kind', 'times']);
        $did = $rows->map(fn (object $one): array => ['user' => $one->user_id === null ? null : (int) $one->user_id, 'kind' => (string) $one->kind, 'times' => (int) $one->times])->all();

        foreach ($this->leads->people($listingId, $from, $to) as $one) {
            foreach ($one['did'] as $kind) {
                $did[] = ['user' => $one['user'], 'kind' => $kind, 'times' => 1];
            }
        }

        $all = collect($did);
        // Somebody who is not signed in cannot be told apart, so each time counts.
        $count = fn (string $kind): int => $all->where('kind', $kind)->whereNotNull('user')->unique('user')->count() + (int) $all->where('kind', $kind)->whereNull('user')->sum('times');
        $order = array_keys(self::SHOWS);

        return [
            'opened' => $count('view'), 'photos' => $count('allphotos'), 'asked' => $count('asked'), 'visits' => $count('visit'), 'started' => max($count('offerstart'), $count('offer')), 'offers' => $count('offer'),
            'people' => array_values($all->whereNotNull('user')->whereIn('kind', $order)->groupBy('user')->map(function (Collection $some, int|string $user) use ($listingId, $order): array {
                $kinds = array_values(array_intersect($order, $some->pluck('kind')->unique()->all()));

                return ['code' => Pulse::code($listingId, (int) $user), 'level' => Pulse::level(array_sum(array_map(fn (string $kind): int => Pulse::POINTS[$kind], $kinds))), 'did' => array_map(fn (string $kind): string => self::SHOWS[$kind], $kinds), 'rank' => array_sum(array_map(fn (string $kind): int => Pulse::POINTS[$kind], $kinds))];
            })->sortByDesc('rank')->take(100)->map(fn (array $one): array => ['code' => $one['code'], 'level' => $one['level'], 'did' => $one['did']])->all()),
        ];
    }
}
