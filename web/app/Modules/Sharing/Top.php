<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\People\Contracts\Faces;
use App\Modules\Search\Contracts\HomeLists;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Who brought the most people to homes. Only a real opened link counts: not a robot, and not the sharer's own browser. */
final readonly class Top
{
    /** The number of the home at the end of the address of its page. */
    private const HOME = "(substring(share_links.path from '([0-9]+)$'))::bigint";

    public function __construct(private Faces $faces, private HomeLists $lists) {}

    /**
     * @param  list<int>|null  $homes  only these homes; null is every home
     * @return array{people: list<array<string, mixed>>, homes: list<array{home: array<string, mixed>, people: int, sharers: list<array<string, mixed>>}>, suburbs: list<string>, totals: array{people: int, sharers: int, homes: int, asked: int}}
     */
    public function of(?array $homes, CarbonImmutable $since, ?string $suburb): array
    {
        $each = $this->visits($homes, $since)->selectRaw(self::HOME.' as home, count(distinct visitor) as people')->groupByRaw(self::HOME)->orderByDesc('people')->limit(300)->pluck('people', 'home')->map(fn (mixed $one): int => (int) $one)->all();
        $cards = [];

        foreach ($this->lists->some(array_map(intval(...), array_keys($each))) as $card) {
            $cards[(int) $card['id']] = $card;
        }

        $suburbs = array_values(array_unique(array_map(fn (array $card): string => (string) $card['suburb'], $cards)));
        sort($suburbs);

        if ($suburb !== null) {
            $cards = array_filter($cards, fn (array $card): bool => $card['suburb'] === $suburb);
            $homes = array_keys($cards);
        }

        $rows = $this->visits($homes, $since)->selectRaw('share_links.user_id, count(distinct visitor) as people, count(distinct '.self::HOME.') as homes')->groupBy('share_links.user_id')->orderByDesc('people')->orderBy('share_links.user_id')->limit(50)->get();
        $steps = $this->steps($homes, $since);
        $best = array_slice(array_values(array_filter(array_keys($each), fn (int $id): bool => isset($cards[$id]))), 0, 8);
        $sharers = $best === [] ? [] : DB::query()->fromSub($this->visits($best, $since)->selectRaw(self::HOME.' as home, share_links.user_id, count(distinct visitor) as people, row_number() over (partition by '.self::HOME.' order by count(distinct visitor) desc, share_links.user_id) as place')->groupByRaw(self::HOME.', share_links.user_id'), 'ranks')->where('place', '<=', 5)->orderBy('place')->get()->all();
        $faces = $this->faces->of(array_values(array_unique([...$rows->map(fn (stdClass $one): int => (int) $one->user_id)->all(), ...array_map(fn (stdClass $one): int => (int) $one->user_id, $sharers)])));
        $total = $this->visits($homes, $since)->selectRaw('count(distinct visitor) as people, count(distinct share_links.user_id) as sharers, count(distinct '.self::HOME.') as homes')->first();

        return [
            'people' => array_values($rows->filter(fn (stdClass $one): bool => isset($faces[(int) $one->user_id]))->map(fn (stdClass $one): array => ['id' => (int) $one->user_id, ...$faces[(int) $one->user_id], 'people' => (int) $one->people, 'homes' => (int) $one->homes, ...array_map(fn (string $step): int => $steps[(int) $one->user_id][$step] ?? 0, ['asked' => 'asked', 'came' => 'came', 'bought' => 'bought'])])->all()),
            'homes' => array_map(fn (int $id): array => ['home' => $cards[$id], 'people' => $each[$id], 'sharers' => array_values(array_map(fn (stdClass $one): array => [...$faces[(int) $one->user_id], 'id' => (int) $one->user_id, 'people' => (int) $one->people], array_filter($sharers, fn (stdClass $one): bool => (int) $one->home === $id && isset($faces[(int) $one->user_id]))))], $best),
            'suburbs' => $suburbs, 'totals' => ['people' => (int) ($total->people ?? 0), 'sharers' => (int) ($total->sharers ?? 0), 'homes' => (int) ($total->homes ?? 0), 'asked' => array_sum(array_column($steps, 'asked'))],
        ];
    }

    /** @param list<int>|null $homes */
    private function visits(?array $homes, CarbonImmutable $since): Builder
    {
        return DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->whereRaw("share_links.path ~ '^/property/([a-z0-9-]*-)?[0-9]{1,18}$'")->where('share_visits.created_at', '>=', $since)->when($homes !== null, fn (Builder $some) => $some->whereIn(DB::raw(self::HOME), $homes));
    }

    /**
     * How many people did more than look, for each sharer.
     *
     * @param  list<int>|null  $homes
     * @return array<int, array<string, int>>
     */
    private function steps(?array $homes, CarbonImmutable $since): array
    {
        $found = [];

        foreach (DB::table('share_steps as s')->join('share_visits', fn ($join) => $join->on('share_visits.visitor', '=', 's.visitor')->on('share_visits.created_at', '<=', 's.created_at'))->join('share_links', 'share_links.id', '=', 'link_id')
            ->whereRaw("share_links.path ~ ('^/property/(.+-)?' || s.listing_id || '$')")->where('s.created_at', '>=', $since)->when($homes !== null, fn (Builder $some) => $some->whereIn('s.listing_id', $homes))->selectRaw('share_links.user_id, s.step, count(distinct s.person) as total')->groupBy('share_links.user_id', 's.step')->get() as $one) {
            $found[(int) $one->user_id][(string) $one->step] = (int) $one->total;
        }

        return $found;
    }
}
