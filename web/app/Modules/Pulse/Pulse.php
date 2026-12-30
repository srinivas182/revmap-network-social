<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything that happened around one home in some days. The page and the files read the same numbers.
 *
 * @phpstan-type Day array{at: string, views: int, acts: int, asks: int}
 * @phpstan-type Member array{code: string, points: int, level: string, days: int, last: string, did: list<array{label: string, times: int}>}
 * @phpstan-type Report array{counts: array<string, int>, days: list<Day>, busiest: string|null, hours: list<int>, week: list<int>, ways: list<array{label: string, value: int}>, members: list<Member>, guests: int}
 */
final readonly class Pulse
{
    /** What each thing says about how serious someone is. Plain sums, so an agent can explain them. */
    public const POINTS = ['view' => 1, 'photos' => 1, 'allphotos' => 3, 'map' => 2, 'plan' => 3, 'video' => 3, 'tour' => 3, 'times' => 4, 'cost' => 4, 'papers' => 5, 'share' => 6, 'save' => 8, 'call' => 10, 'asked' => 15, 'visit' => 20, 'offerstart' => 15, 'offer' => 40];

    public const AGAIN = 5;

    public const HOT = 40;

    public const WARM = 15;

    /** The same thing over and over in one day says nothing new. */
    private const MOST_A_DAY = 3;

    public function __construct(private HomeViews $views, private LeadFacts $leads, private HomeLists $lists, private ShareTrail $trail) {}

    /** @return Report */
    public function of(int $home, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->rows($home, $from, $to);
        $sum = fn (string $kind): int => (int) $rows->where('kind', $kind)->sum('times');
        $seen = $this->views->between($home, $from, $to);
        $asks = $this->leads->people($home, $from, $to->endOfDay());
        $shares = $this->trail->ofHome($home, $from, $to->endOfDay());
        $people = $this->members($home, $rows, $asks);
        $asked = count($asks);
        $days = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $on = $day->toDateString();
            $days[] = ['at' => $on, 'views' => 0, 'acts' => (int) $rows->where('day', $on)->where('kind', '<>', 'view')->sum('times'), 'asks' => count(array_filter($asks, fn (array $one): bool => $one['day'] === $on))];
        }

        $each = $this->views->each($home, $from, $to);
        $days = array_map(fn (array $one): array => [...$one, 'views' => $each[$one['at']] ?? 0], $days);
        $busiest = collect($days)->sortByDesc(fn (array $one): int => $one['views'] + $one['acts'] + $one['asks'])->first();

        return [
            'counts' => [
                'views' => $seen['views'], 'people' => $seen['people'], 'saves' => $sum('save'), 'savesAll' => $this->lists->saves($home), 'times' => $sum('times'), 'shares' => $sum('share'), 'brought' => $shares['people'], 'map' => $sum('map'), 'plan' => $sum('plan'), 'video' => $sum('video'), 'photos' => $sum('photos'), 'tour' => $sum('tour'), 'papers' => $sum('papers'), 'cost' => $sum('cost'), 'calls' => $sum('call'),
                'asks' => $asked, 'visits' => count(array_filter($asks, fn (array $one): bool => in_array('visit', $one['did'], true))),
            ],
            'days' => $days, 'busiest' => $busiest !== null && $busiest['views'] + $busiest['acts'] + $busiest['asks'] > 0 ? $busiest['at'] : null,
            'hours' => array_map(fn (int $hour): int => (int) $rows->where('hour', $hour)->sum('times'), range(0, 23)),
            'week' => array_map(fn (int $day): int => (int) $rows->filter(fn (object $one): bool => CarbonImmutable::parse($one->day)->dayOfWeekIso === $day)->sum('times'), range(1, 7)),
            'ways' => array_values(collect(Beat::WAYS)->map(fn (string $label, string $key): array => ['label' => $label, 'value' => (int) $rows->where('kind', 'share')->where('way', $key)->sum('times')])->filter(fn (array $one): bool => $one['value'] > 0)->sortByDesc('value')->all()),
            'members' => $people, 'guests' => (int) $rows->whereNull('user_id')->sum('times'),
        ];
    }

    /** @return Collection<int, \stdClass> */
    private function rows(int $home, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('home_pulses')->where('listing_id', $home)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->get(['user_id', 'kind', 'way', 'day', 'hour', 'times']);
    }

    /**
     * Members by how serious they seem. The agent gets a code and never a name: whoever wants to be known sends an enquiry.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @param  list<array{user: int|null, day: string, did: list<string>}>  $asks
     * @return list<Member>
     */
    private function members(int $home, Collection $rows, array $asks): array
    {
        $all = $rows->whereNotNull('user_id')->map(fn (object $one): array => ['user' => (int) $one->user_id, 'day' => (string) $one->day, 'kind' => (string) $one->kind, 'times' => (int) $one->times])->values()->all();

        foreach ($asks as $one) {
            foreach ($one['user'] === null ? [] : $one['did'] as $kind) {
                $all[] = ['user' => $one['user'], 'day' => $one['day'], 'kind' => $kind, 'times' => 1];
            }
        }

        $labels = [...Beat::KINDS, 'asked' => 'Sent an enquiry', 'visit' => 'Booked an inspection', 'offer' => 'Made an offer'];

        return array_values(collect($all)->groupBy('user')->map(function (Collection $did, int $user) use ($home, $labels): array {
            $days = $did->pluck('day')->unique();
            $points = (int) $did->groupBy(fn (array $one): string => $one['day'].$one['kind'])->sum(fn (Collection $same): int => min(self::MOST_A_DAY, (int) $same->sum('times')) * (self::POINTS[$same->first()['kind'] ?? ''] ?? 0)) + ($days->count() - 1) * self::AGAIN;

            return [
                'code' => self::code($home, $user), 'points' => $points, 'level' => self::level($points), 'days' => $days->count(), 'last' => (string) $days->max(),
                'did' => array_values($did->groupBy('kind')->map(fn (Collection $same, string $kind): array => ['label' => $labels[$kind] ?? $kind, 'times' => (int) $same->sum('times')])->sortByDesc(fn (array $one, string $kind): int => self::POINTS[$kind] ?? 0)->all()),
            ];
        })->sortByDesc('points')->all());
    }

    /** The same person has another code at each home, so nobody can follow them. */
    public static function code(int $home, int $user): string
    {
        return 'M-'.strtoupper(substr(hash_hmac('sha256', "pulse.{$home}.{$user}", (string) config('app.key')), 0, 6));
    }

    public static function level(int $points): string
    {
        return $points >= self::HOT ? 'Hot' : ($points >= self::WARM ? 'Warm' : 'Looking');
    }
}
