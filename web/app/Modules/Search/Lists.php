<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Search\Contracts\SearchEngine;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Lists implements HomeLists
{
    /** Fewer prices than this would point at single homes, and say nothing about the suburb. */
    private const ENOUGH = 5;

    public function __construct(private readonly SearchEngine $engine) {}

    public function newest(int $most): array
    {
        return $this->cards(DB::table('search_homes')->where('market', 'buy')->whereRaw("jsonb_array_length(card->'photos') > 0")->orderBy('basic')->orderByDesc('since')->orderByDesc('listing_id'), $most);
    }

    public function of(string $who, int $id, array $markets, int $most, ?int $except = null): array
    {
        return $this->cards(DB::table('search_homes')->where($this->whose($who, $id))->whereIn('market', $markets)->when($except !== null, fn (Builder $query) => $query->where('listing_id', '<>', $except))->orderByRaw("market in ('sold', 'let'), jsonb_array_length(card->'photos') = 0")->orderByDesc('since'), $most);
    }

    public function toShare(array $like, array $not, int $most): array
    {
        $near = DB::table('search_homes')->whereIn('listing_id', $like)->distinct()->pluck('postcode')->all();

        return $this->cards(DB::table('search_homes')->whereIn('market', ['buy', 'rent'])->whereNotIn('listing_id', $not)->whereRaw("jsonb_array_length(card->'photos') > 0")
            ->when($near !== [], fn (Builder $query) => $query->orderByRaw('postcode in ('.implode(',', array_fill(0, count($near), '?')).') desc', $near))
            ->orderByRaw("coalesce((card->>'bonus')::int, 0) > 0 desc")->orderByDesc('since')->orderByDesc('listing_id'), $most);
    }

    public function pick(string $words, ?int $agentId, ?int $agencyId, int $skip, int $most, bool $isOthers = false): array
    {
        $words = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/^(property )?(no\.?|number|#) ?(?=\d+$)/i', '', trim(str_replace(',', ' ', $words)))));
        $isOwn = ! $isOthers && ($agentId !== null || $agencyId !== null);
        // An agent shares a sale too. For everybody else a home that is gone is only noise.
        $query = DB::table('search_homes')->when($agentId, fn (Builder $some, int $agentId) => $isOthers ? $some->whereRaw('agent_id is distinct from ?', [$agentId])->whereJsonDoesntContain('with_agents', $agentId) : $some->where($this->whose('agent', $agentId)))->when($agencyId !== null, fn (Builder $some) => $isOthers ? $some->whereRaw('agency_id is distinct from ?', [$agencyId]) : $some->where('agency_id', $agencyId))->whereIn('market', $isOwn ? ['buy', 'rent', 'sold', 'let'] : ['buy', 'rent']);
        $isNumber = preg_match('/^\d{1,9}$/', $words) === 1;

        if ($words !== '') {
            // The address on the card is what the public may see, so a hidden street is never found this way.
            $query->where(function (Builder $any) use ($words, $isNumber): void {
                $isNumber && $any->where('listing_id', (int) $words)->when(strlen($words) === 4, fn (Builder $code) => $code->orWhere('postcode', $words));
                $any->orWhere(function (Builder $all) use ($words): void {
                    foreach (array_slice(explode(' ', $words), 0, 6) as $word) {
                        $all->whereRaw("(card->>'address') ilike ?", ['%'.addcslashes($word, '%_\\').'%']);
                    }
                });
            });
            $isNumber && $query->orderByRaw('listing_id = ? desc', [(int) $words]);
        }

        $found = $this->cards($query->orderByRaw("market in ('sold', 'let'), jsonb_array_length(card->'photos') = 0")->orderByDesc('since')->orderByDesc('listing_id')->offset($skip), $most + 1);

        return ['homes' => array_slice($found, 0, $most), 'more' => count($found) > $most];
    }

    public function some(array $ids): array
    {
        $found = collect($this->cards(DB::table('search_homes')->whereIn('listing_id', $ids), count($ids)))->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?array => $found->get($id), $ids)));
    }

    public function saved(int $userId): array
    {
        return array_values(DB::table('saved_homes')->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->where('saved_folders.user_id', $userId)->orderByDesc('saved_homes.id')->limit(60)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all());
    }

    public function counts(string $who, int $id): array
    {
        $found = DB::table('search_homes')->where($this->whose($who, $id))->where(fn (Builder $any) => $any->whereIn('market', ['buy', 'rent'])->orWhereRaw('coalesce(ended_on, since::date) >= ?', [now()->subYear()->toDateString()]))
            ->selectRaw('market, count(*) as total')->groupBy('market')->pluck('total', 'market');

        return ['buy' => (int) ($found['buy'] ?? 0), 'rent' => (int) ($found['rent'] ?? 0), 'sold' => (int) ($found['sold'] ?? 0), 'let' => (int) ($found['let'] ?? 0)];
    }

    public function reach(string $who, int $id): array
    {
        $found = DB::table('search_homes')->where($this->whose($who, $id))->where(fn (Builder $any) => $any->whereIn('market', ['buy', 'rent'])->orWhereRaw('coalesce(ended_on, since::date) >= ?', [now()->subYear()->toDateString()]))
            ->selectRaw("count(distinct suburb) filter (where market in ('buy', 'rent')) as now, count(distinct suburb) filter (where market in ('sold', 'let')) as done, count(distinct suburb) as total")->first();

        return ['now' => (int) ($found->now ?? 0), 'done' => (int) ($found->done ?? 0), 'all' => (int) ($found->total ?? 0)];
    }

    public function like(int $listingId, int $most): array
    {
        $home = DB::table('search_homes')->where('listing_id', $listingId)->first(['suburb', 'postcode', 'kind', 'market', 'price', 'beds']);

        if ($home === null) {
            return [];
        }

        $market = ['sold' => 'buy', 'let' => 'rent'][$home->market] ?? $home->market;

        return $this->cards(DB::table('search_homes')->where(['market' => $market, 'postcode' => $home->postcode, 'kind' => $home->kind])->where('listing_id', '<>', $listingId)
            ->orderByRaw('suburb = ? desc, abs(coalesce(beds, 0) - ?), abs(coalesce(price, 0) - ?)', [$home->suburb, $home->beds ?? 0, $home->price ?? 0]), $most);
    }

    public function nearSchool(string $school, string $market, int $most): array
    {
        $filters = Filters::from(['market' => $market, 'school' => $school]);

        return ['total' => $this->engine->count($filters), 'homes' => array_slice($this->engine->find($filters), 0, $most)];
    }

    public function inSuburb(string $slug, array $markets, int $most): array
    {
        return $this->cards(DB::table('search_homes')->where('suburb', $slug)->whereIn('market', $markets)->orderByDesc('since')->orderByDesc('listing_id'), $most);
    }

    public function suburb(string $slug): array
    {
        $year = now()->subYear()->toDateString();
        $middle = fn (string $market, string $more = ''): string => "case when count(price) filter (where market = '{$market}' and kind = 'residential'{$more}) >= ".self::ENOUGH." then percentile_cont(0.5) within group (order by price) filter (where market = '{$market}' and kind = 'residential'{$more}) end";
        $found = DB::selectOne("select count(*) filter (where market = 'buy') as buy, count(*) filter (where market = 'rent') as rent, count(*) filter (where market = 'sold' and coalesce(ended_on, since::date) >= ?) as sold,
            {$middle('buy')} as asking, {$middle('rent')} as rent_week, {$middle('sold', " and coalesce(ended_on, since::date) >= '{$year}'")} as sold_price from search_homes where suburb = ?", [$year, $slug]);
        $whole = fn (mixed $value): ?int => $value === null ? null : (int) round((float) $value);

        return ['buy' => (int) $found->buy, 'rent' => (int) $found->rent, 'sold' => (int) $found->sold, 'asking' => $whole($found->asking), 'rentWeek' => $whole($found->rent_week), 'soldPrice' => $whole($found->sold_price)];
    }

    public function agentsIn(string $slug, int $most): array
    {
        return array_values(DB::table('search_homes')->where('suburb', $slug)->whereNotNull('agent_id')->selectRaw('agent_id, count(*) as total')->groupBy('agent_id')->orderByDesc('total')->orderBy('agent_id')->limit($most)->pluck('agent_id')->all());
    }

    public function suburbs(int $most): array
    {
        return array_values(DB::table('search_homes')->selectRaw('suburb, count(*) as total')->groupBy('suburb')->orderByDesc('total')->orderBy('suburb')->limit($most)->get()->map(fn (stdClass $one): array => ['slug' => (string) $one->suburb, 'homes' => (int) $one->total])->all());
    }

    public function map(int $after, int $most): array
    {
        return array_values(DB::table('search_homes')->where('listing_id', '>', $after)->orderBy('listing_id')->limit($most)->get(['listing_id', 'since', DB::raw("card->>'slug' as slug")])
            ->map(fn (stdClass $one): array => ['id' => (int) $one->listing_id, 'slug' => (string) $one->slug, 'at' => CarbonImmutable::parse($one->since)->toDateString()])->all());
    }

    public function loved(int $least): array
    {
        return array_values(DB::table('saved_homes')->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->groupBy('listing_id')->havingRaw('count(distinct saved_folders.user_id) >= ?', [$least])->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function saves(int $listingId): int
    {
        return DB::table('saved_homes')->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->where('listing_id', $listingId)->distinct()->count('saved_folders.user_id');
    }

    public function savedBy(int $userId, array $ids): array
    {
        return array_values(DB::table('saved_homes')->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->where('saved_folders.user_id', $userId)->whereIn('listing_id', $ids)->distinct()->pluck('listing_id')->all());
    }

    public function place(int $listingId): ?array
    {
        return $this->spot($listingId, true);
    }

    public function area(int $listingId): ?array
    {
        return $this->spot($listingId, false);
    }

    /** @return array{lat: float, lng: float}|null */
    private function spot(int $listingId, bool $isExact): ?array
    {
        $found = DB::table('search_homes')->where('listing_id', $listingId)->where('exact', $isExact)->whereNotNull('place')->selectRaw('place[0] as lng, place[1] as lat')->first();

        return $found === null ? null : ['lat' => (float) $found->lat, 'lng' => (float) $found->lng];
    }

    /** @return Closure(Builder): Builder homes of an agency, or of an agent, also when a colleague is named first */
    private function whose(string $who, int $id): Closure
    {
        return fn (Builder $some): Builder => $who === 'agent' ? $some->where('agent_id', $id)->orWhereJsonContains('with_agents', $id) : $some->where('agency_id', $id);
    }

    /** @return list<array<string, mixed>> */
    private function cards(Builder $query, int $most): array
    {
        $cards = array_values($query->limit($most)->pluck('card')->map(fn (string $card): array => json_decode($card, true, flags: JSON_THROW_ON_ERROR))->all());
        // The sign “Make an offer” stands on every card, wherever the card is.
        $ids = array_map(fn (array $one): int => (int) $one['id'], $cards);
        $rounds = app(HomeOffers::class)->among($ids);
        $ends = $rounds === [] ? [] : app(HomeOffers::class)->clocks($ids);

        return $rounds === [] ? $cards : array_map(fn (array $one): array => isset($rounds[$one['id']]) ? [...$one, 'offer' => $rounds[$one['id']], ...(isset($ends[$one['id']]) ? ['offerEnds' => $ends[$one['id']]] : [])] : $one, $cards);
    }
}
