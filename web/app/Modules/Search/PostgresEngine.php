<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Billing\Contracts\PackagePrices;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Places\Contracts\Schools;
use App\Modules\Search\Contracts\Marks;
use App\Modules\Search\Contracts\SearchEngine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class PostgresEngine implements SearchEngine
{
    /** Homes in Early Access stand in a table of their own, so no page can show them by mistake. */
    private string $table = 'search_homes';

    /** @var list<int>|null only these homes */
    private ?array $only = null;

    public function __construct(private readonly Schools $schools) {}

    public function early(?array $only = null): self
    {
        $engine = clone $this;
        $engine->table = 'search_early';
        $engine->only = $only;

        return $engine;
    }

    private function rows(): Builder
    {
        return DB::table($this->table)->when($this->only !== null, fn (Builder $query) => $query->whereIn('listing_id', (array) $this->only));
    }

    /** Features with a sign on the card of a Basic package. */
    private const SIGNS = 5;

    private const COLUMNS = 14;

    private const ROWS = 10;

    /** Degrees across. Half a degree is about 45 kilometres. */
    private const WIDE = 0.5;

    public function put(PublicHome $home, ?float $lat, ?float $lng, bool $exact, bool $isBasic = false): void
    {
        $slug = Str::slug("{$home->suburb} {$home->state} {$home->postcode}");

        DB::statement('
            insert into '.$this->table.' (listing_id, market, status, kind, category, price, beds, baths, cars, land, suburb, state, postcode, exact, next_visit, since, card, agent_id, with_agents, agency_id, ended_on, place, features, marks, words, floor, auction, is_new, basic)
            values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?::jsonb, ?, ?::jsonb, ?, ?, case when ?::float8 is null then null else point(?::float8, ?::float8) end, array(select jsonb_array_elements_text(?::jsonb)), ?, to_tsvector(\'english\', ?), ?, ?, ?, ?)
            on conflict (listing_id) do update set market = excluded.market, status = excluded.status, kind = excluded.kind, category = excluded.category, price = excluded.price, beds = excluded.beds, baths = excluded.baths, cars = excluded.cars,
                land = excluded.land, suburb = excluded.suburb, state = excluded.state, postcode = excluded.postcode, exact = excluded.exact, next_visit = excluded.next_visit, since = excluded.since, card = excluded.card, agent_id = excluded.agent_id, with_agents = excluded.with_agents, agency_id = excluded.agency_id, ended_on = excluded.ended_on, place = excluded.place, features = excluded.features, marks = excluded.marks, words = excluded.words, floor = excluded.floor, auction = excluded.auction, is_new = excluded.is_new, basic = excluded.basic',
            [
                $home->id, $home->market, $home->status, $home->kind, $home->category, $home->price, $home->beds, $home->baths, $home->cars, $home->land, $slug, $home->state, $home->postcode, $exact ? 'true' : 'false', $home->status === 'coming_soon' ? null : $home->nextVisit, $home->since,
                json_encode($isBasic ? self::small($home->card, $home->features) : $home->card, JSON_THROW_ON_ERROR), $home->agentId, json_encode($home->withAgents, JSON_THROW_ON_ERROR), $home->agencyId, $home->endedOn, $lng, $lng, $lat, json_encode($home->features, JSON_THROW_ON_ERROR), Marks::of($home->features), mb_substr($home->words.' '.implode(' ', $home->features), 0, 20000),
                $home->floor, $home->isAuction ? 'true' : 'false', $home->isNew === null ? null : ($home->isNew ? 'true' : 'false'), $isBasic ? 'true' : 'false',
            ]);
    }

    public function remove(int $listingId): void
    {
        $this->rows()->where('listing_id', $listingId)->delete();
    }

    public function among(Filters $filters, array $ids): array
    {
        $fit = $ids === [] ? [] : $this->query($filters)->whereIn('listing_id', $ids)->pluck('listing_id')->all();

        return array_values(array_intersect($ids, $fit));
    }

    public function place(int $listingId, array $boosted, int $most): ?array
    {
        $home = $this->rows()->where('listing_id', $listingId)->first(['market', 'suburb', 'since', 'basic']);

        if ($home === null) {
            return null;
        }

        $near = fn (): Builder => $this->rows()->where(['market' => $home->market, 'suburb' => $home->suburb]);
        $tops = $boosted === [] ? [] : array_slice(array_values(array_intersect($boosted, $near()->whereIn('listing_id', $boosted)->pluck('listing_id')->all())), 0, $most);
        $at = array_search($listingId, $tops, true);

        return ['place' => $at !== false ? $at + 1 : count($tops) + 1 + $near()->whereNotIn('listing_id', $tops)->whereRaw('(not basic, since, listing_id) > (?, ?::timestamptz, ?)', [$home->basic ? 'false' : 'true', $home->since, $listingId])->count(), 'of' => $near()->count()];
    }

    public function find(Filters $filters, array $tops = []): array
    {
        return $this->page($filters, $tops)['homes'];
    }

    public function page(Filters $filters, array $tops = []): array
    {
        // A small result is sorted from its own rows. A big one follows an index. Either way the page comes fast.
        $few = $this->query($filters)->limit(self::COUNT_TO + 1)->pluck('listing_id')->all();
        // By best match looks at the first of them only, because each one must be compared.
        $query = count($few) <= self::COUNT_TO || $filters->sort === 'match' || $filters->some ? $this->rows()->whereIn('listing_id', $few) : $this->query($filters);
        $tops === [] || $query->whereNotIn('listing_id', $tops);
        match ($filters->some ? 'match' : $filters->sort) {
            'low' => $query->orderByRaw('price asc nulls last')->orderBy('listing_id'),
            'high' => $query->orderByRaw('price desc nulls last')->orderByDesc('listing_id'),
            'old' => $query->orderBy('since')->orderBy('listing_id'),
            'match' => $query->orderByRaw('cardinality(array(select unnest(features) intersect select jsonb_array_elements_text(?::jsonb))) desc', [json_encode($filters->features, JSON_THROW_ON_ERROR)])->orderByDesc('since')->orderByDesc('listing_id'),
            'visit' => $query->orderByRaw('next_visit asc nulls last')->orderByDesc('listing_id'),
            default => $query->orderByDesc('since')->orderByDesc('listing_id'),
        };

        $ids = self::basicLast($query, max(0, ($filters->page - 1) * Filters::PAGE - count($tops)), max(0, Filters::PAGE - count(self::onPage($filters, $tops))));
        // The cards are read last, and only for this page. The rest of the work stays inside the indexes.
        $cards = $this->rows()->whereIn('listing_id', $ids)->get(['listing_id', 'card', 'next_visit'])->keyBy('listing_id');
        $page = [];

        foreach ($ids as $id) {
            $one = $cards->get($id);
            $one === null || $page[] = [...json_decode($one->card, true, flags: JSON_THROW_ON_ERROR), 'visit' => $one->next_visit === null ? null : CarbonImmutable::parse($one->next_visit)->toIso8601String()];
        }

        // The search above already counted as far as we count.
        return ['homes' => $page, 'total' => count($few)];
    }

    /**
     * The card of a Basic package: the photos on the left and the facts beside them, without the agent and the agency (Wes, 2 January 2027).
     *
     * @param  array<string, mixed>  $card
     * @param  list<string>  $features
     * @return array<string, mixed>
     */
    private static function small(array $card, array $features): array
    {
        return [...$card, 'small' => true, 'photos' => array_slice((array) ($card['photos'] ?? []), 0, PackagePrices::BASIC_PHOTOS), 'agency' => '', 'agencyLogo' => null, 'colour' => null, 'agent' => null, 'agentPhoto' => null, 'headline' => null, 'signs' => array_slice($features, 0, self::SIGNS)];
    }

    /**
     * Homes with a Basic package stand under all others, whatever the order. Two short questions, so each one follows its index.
     *
     * @return list<int>
     */
    private static function basicLast(Builder $query, int $from, int $most): array
    {
        $read = fn (Builder $some): array => array_map(intval(...), array_values($some->pluck('listing_id')->all()));
        $ids = $read((clone $query)->whereRaw('not basic')->offset($from)->limit($most));

        if (count($ids) === $most) {
            return $ids;
        }

        $others = $ids !== [] || $from === 0 ? $from + count($ids) : (clone $query)->whereRaw('not basic')->reorder()->count();

        return [...$ids, ...$read($query->whereRaw('basic')->offset(max(0, $from - $others))->limit($most - count($ids)))];
    }

    /**
     * The homes on top that belong on this page. There can be more of them than fit on the first.
     *
     * @param  list<int>  $tops
     * @return list<int>
     */
    public static function onPage(Filters $filters, array $tops): array
    {
        return array_slice($tops, ($filters->page - 1) * Filters::PAGE, Filters::PAGE);
    }

    public function count(Filters $filters): int
    {
        return DB::query()->fromSub($this->query($filters)->select('listing_id')->limit(self::COUNT_TO + 1), 'found')->count();
    }

    public function spots(array $ids): array
    {
        return $this->rows()->whereIn('listing_id', $ids)->whereNotNull('place')->selectRaw('listing_id, place[0] as lng, place[1] as lat')->get()
            ->mapWithKeys(fn (stdClass $one): array => [(int) $one->listing_id => [round((float) $one->lng, 6), round((float) $one->lat, 6)]])->all();
    }

    public function agentsOf(array $ids): array
    {
        return $this->rows()->whereIn('listing_id', $ids)->whereNotNull('agent_id')->pluck('agent_id', 'listing_id')->map(fn (mixed $one): int => (int) $one)->all();
    }

    public function features(Filters $filters): array
    {
        return Cache::flexible('feature-counts:'.hash('xxh128', json_encode($filters->toArray(), JSON_THROW_ON_ERROR)), [300, 3600], fn (): array => DB::query()
            ->fromSub($this->query($filters)->select('features')->limit(20000), 'found')->selectRaw('unnest(features) as name, count(*) as total')->groupBy('name')->limit(500)->pluck('total', 'name')->map(fn (mixed $total): int => (int) $total)->all());
    }

    public function pins(Filters $filters, array $box): array
    {
        [$west, $south, $east, $north] = $box;
        // The grid stands still while the map moves, so circles do not jump. Its step is a power of two.
        $across = 2 ** ceil(log(max(0.0005, ($east - $west) / self::COLUMNS), 2));
        $down = 2 ** ceil(log(max(0.0005, ($north - $south) / self::ROWS), 2));

        if ($east - $west <= self::WIDE) {
            return $this->circles($filters, $box, $across, $down, false);
        }

        // A whole state counts every home in it. Whole squares are kept for a while, so the next person gets them at once.
        $box = [floor($west / $across) * $across, floor($south / $down) * $down, ceil($east / $across) * $across, ceil($north / $down) * $down];

        // What one member may open is never kept for the next person.
        if ($this->only !== null) {
            return $this->circles($filters, $box, $across, $down, true);
        }

        return Cache::flexible('pins:'.hash('xxh128', json_encode([$filters->toArray(), $box, $across, $down], JSON_THROW_ON_ERROR)), [300, 3600], fn (): array => $this->circles($filters, $box, $across, $down, true));
    }

    /**
     * @param  array{float, float, float, float}  $box
     * @return list<array{lng: float, lat: float, count: int, id: int, price: string}>
     */
    private function circles(Filters $filters, array $box, float $across, float $down, bool $wide): array
    {
        [$west, $south, $east, $north] = $box;
        // The map index is quick for a town. For a state, plain edges let the database count from one narrow index.
        $found = $this->query($filters)
            ->when($wide, fn (Builder $query) => $query->whereRaw('place[0] between ? and ? and place[1] between ? and ?', [$west, $east, $south, $north]), fn (Builder $query) => $query->whereRaw('place <@ box(point(?, ?), point(?, ?))', $box))
            ->selectRaw('avg(place[0]) as lng, avg(place[1]) as lat, count(*) as total, min(listing_id) as id')
            ->groupByRaw('floor(place[0] / ?), floor(place[1] / ?)', [$across, $down])->limit(400)->get();
        // Only a home that stands alone shows its price.
        $prices = $this->rows()->whereIn('listing_id', $found->where('total', 1)->pluck('id'))->selectRaw("listing_id, card->>'price' as price")->pluck('price', 'listing_id');

        return array_values($found->map(fn (stdClass $one): array => ['lng' => round((float) $one->lng, 6), 'lat' => round((float) $one->lat, 6), 'count' => (int) $one->total, 'id' => (int) $one->id, 'price' => (string) ($prices[$one->id] ?? '')])->all());
    }

    public function edges(Filters $filters): ?array
    {
        $found = DB::query()->fromSub($this->query($filters)->select('place')->whereNotNull('place')->limit(20000), 'found')
            ->selectRaw('min(place[0]) as west, min(place[1]) as south, max(place[0]) as east, max(place[1]) as north')->first();

        return $found?->west === null ? null : [(float) $found->west, (float) $found->south, (float) $found->east, (float) $found->north];
    }

    public function near(Filters $filters, int $id, array $box): array
    {
        $found = $id > 0 ? $this->rows()->where('listing_id', $id) : $this->query($filters)->whereRaw('place <@ box(point(?, ?), point(?, ?))', $box);

        return array_values($found->limit(20)->pluck('card')->map(fn (string $card): array => json_decode($card, true, flags: JSON_THROW_ON_ERROR))->all());
    }

    public function has(array $ids): array
    {
        return $this->rows()->whereIn('listing_id', $ids)->selectRaw('listing_id, to_jsonb(features) as list')->pluck('list', 'listing_id')->map(fn (string $list): array => array_values(array_map(strval(...), (array) json_decode($list, true, flags: JSON_THROW_ON_ERROR))))->all();
    }

    public function fits(Filters $filters, int $listingId): bool
    {
        return $this->query($filters)->where('listing_id', $listingId)->exists();
    }

    /** Every filter is an "and". Nothing here ever widens a search by itself. */
    public function query(Filters $filters): Builder
    {
        $states = array_values(array_filter($filters->places, fn (string $one): bool => in_array($one, ['vic', 'nsw', 'qld', 'wa', 'sa', 'tas', 'act', 'nt'], true)));
        $postcodes = array_values(array_filter($filters->places, fn (string $one): bool => preg_match('/^\d{4}$/', $one) === 1));
        $suburbs = array_values(array_diff($filters->places, $states, $postcodes));

        return $this->rows()->where('market', $filters->market)
            ->when($filters->places !== [], fn (Builder $query) => $query->where(function (Builder $any) use ($states, $postcodes, $suburbs): void {
                $suburbs === [] || $any->orWhereIn('suburb', $suburbs);
                $postcodes === [] || $any->orWhereIn('postcode', $postcodes);
                $states === [] || $any->orWhereIn('state', array_map(Str::upper(...), $states));
            }))
            ->when($filters->kinds !== [], fn (Builder $query) => $query->whereIn('kind', $filters->kinds))
            ->when($filters->types !== [], fn (Builder $query) => $query->whereIn('category', $filters->types))
            ->when($filters->not !== [], fn (Builder $query) => $query->whereNotIn('category', $filters->not))
            // A home without a price can never prove that it fits, so it goes to its own group.
            ->when($filters->unpriced, fn (Builder $query) => $query->whereNull('price'), fn (Builder $query) => $query
                ->when($filters->min !== null, fn (Builder $query) => $query->where('price', '>=', $filters->min))
                ->when($filters->max !== null, fn (Builder $query) => $query->where('price', '<=', $filters->max)))
            ->when($filters->beds !== null, fn (Builder $query) => $query->where('beds', in_array('beds', $filters->exact, true) ? '=' : '>=', $filters->beds))
            ->when($filters->baths !== null, fn (Builder $query) => $query->where('baths', in_array('baths', $filters->exact, true) ? '=' : '>=', $filters->baths))
            ->when($filters->cars !== null, fn (Builder $query) => $query->where('cars', in_array('cars', $filters->exact, true) ? '=' : '>=', $filters->cars))
            ->when($filters->land !== null, fn (Builder $query) => $query->where('land', '>=', $filters->land))
            ->when($filters->landmax !== null, fn (Builder $query) => $query->where('land', '<=', $filters->landmax))
            ->when($filters->floor !== null, fn (Builder $query) => $query->where('floor', '>=', $filters->floor))
            ->when($filters->floormax !== null, fn (Builder $query) => $query->where('floor', '<=', $filters->floormax))
            ->when($filters->age !== null, fn (Builder $query) => $query->where('is_new', $filters->age === 'new'))
            ->when($filters->method !== null, fn (Builder $query) => $query->where('auction', $filters->method === 'auction'))
            ->when($filters->firm, fn (Builder $query) => $query->where('status', '<>', 'under_offer'))
            ->when($filters->box !== [], fn (Builder $query) => $query->whereRaw('place <@ box(point(?, ?), point(?, ?))', $filters->box))
            ->when($filters->days !== null, fn (Builder $query) => $query->where('since', '>=', now()->subDays((int) $filters->days)))
            ->when($filters->snb, fn (Builder $query) => $query->whereRaw("card->>'bonus' is not null"))
            // By best match, the wishes only decide the order.
            ->when($filters->some && $filters->features !== [], fn (Builder $query) => $query->whereRaw('features && array(select jsonb_array_elements_text(?::jsonb))', [json_encode($filters->features, JSON_THROW_ON_ERROR)]))
            ->when(! $filters->some && $filters->sort !== 'match' && array_intersect($filters->features, Marks::NAMES) !== [], fn (Builder $query) => $query->whereRaw('marks & ? = ?', array_fill(0, 2, Marks::of($filters->features))))
            ->when(! $filters->some && $filters->sort !== 'match' && array_diff($filters->features, Marks::NAMES) !== [], fn (Builder $query) => $query->whereRaw('features @> array(select jsonb_array_elements_text(?::jsonb))', [json_encode(array_values(array_diff($filters->features, Marks::NAMES)), JSON_THROW_ON_ERROR)]))
            ->when($filters->words !== [], function (Builder $query) use ($filters): void {
                foreach ($filters->words as $word) {
                    $query->whereRaw("words @@ phraseto_tsquery('english', ?)", [$word]);
                }
            })
            // Only homes with an exact place, because a suburb's middle says nothing about a drawn line.
            ->when($filters->area !== [], fn (Builder $query) => $query->where('exact', true)->whereRaw('place <@ ?::polygon', ['('.implode(',', array_map(fn (array $one): string => "({$one[0]},{$one[1]})", $filters->area)).')']))
            ->when($filters->school !== null, fn (Builder $query) => $this->school($query, (string) $filters->school))
            ->when($filters->visits, fn (Builder $query) => $query->whereBetween('next_visit', [now(), now()->addDays(7)]));
    }

    /** Only homes with an exact place, because a street can be the edge of a zone. */
    private function school(Builder $query, string $slug): void
    {
        $reach = $this->schools->reach($slug);

        if ($reach === null) {
            $query->whereRaw('false');

            return;
        }

        $query->where('exact', true);

        if ($reach['zones'] !== []) {
            $query->whereRaw('('.implode(' or ', array_fill(0, count($reach['zones']), 'place <@ ?::polygon')).')', $reach['zones']);

            foreach ($reach['holes'] as $hole) {
                $query->whereRaw('not place <@ ?::polygon', [$hole]);
            }

            return;
        }

        [$lat, $lng, $km] = [$reach['lat'], $reach['lng'], Schools::NEAR_KM];
        [$down, $across] = [$km / 110.57, $km / (111.32 * cos(deg2rad($lat)))];
        $query->whereRaw('place <@ box(point(?, ?), point(?, ?))', [$lng - $across, $lat - $down, $lng + $across, $lat + $down])
            ->whereRaw('((place[0] - ?) * cos(radians(?)) * 111.32) ^ 2 + ((place[1] - ?) * 110.57) ^ 2 <= ? ^ 2', [$lng, $lat, $lat, $km]);
    }
}
