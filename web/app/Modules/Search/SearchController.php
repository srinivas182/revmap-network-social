<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Adverts\Contracts\SiteBanners;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Integrations\Contracts\MapSource;
use App\Modules\Listings\Contracts\HomeFeatures;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Schools;
use App\Modules\Places\Contracts\Suburb;
use App\Modules\Reviews\Contracts\AgentStars;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Search\Contracts\Marks;
use App\Modules\Search\Contracts\SearchEngine;
use App\Modules\Search\Contracts\TopPlaces;
use App\Platform\Features\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The public search page, its map and plain-word search. */
final class SearchController
{
    /** The region where SRE starts. West, south, east, north. */
    private const GEELONG = [144.10, -38.35, 144.72, -37.98];

    public function __construct(private readonly SearchEngine $engine, private readonly PlaceFinder $places, private readonly Features $features, private readonly MapSource $maps, private readonly Schools $schools, private readonly TopPlaces $paid, private readonly HomeLists $lists, private readonly EarlyHomes $early) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $filters = Filters::from($request->query());
        $names = array_map(fn (Suburb $one): string => $one->label(), $this->places->named($filters->places));
        $user = $request->user();
        $user = $user instanceof User ? $user : null;
        $mine = $this->early->open($user);

        // Without a key, or when nothing is open, the page of Early Access says when the next home comes.
        if ($filters->early && $mine === []) {
            return redirect('/early');
        }

        $engine = $this->engine($filters, $user);
        $isEarly = $filters->early;
        $map = $this->features->enabled('search.map', $user) ? $this->maps->current() : null;

        $school = $filters->school === null ? null : $this->schools->find($filters->school);

        // Homes with no price are counted apart, only when someone set a price.
        $unpriced = ! $isEarly && $filters->hasPrice() && ! $filters->unpriced ? Cache::flexible('unpriced:'.hash('xxh128', json_encode($filters->with(['page' => 1, 'sort' => 'new'])->toArray(), JSON_THROW_ON_ERROR)), [300, 3600], fn (): int => $engine->count($filters->with(['unpriced' => true]))) : 0;
        // Paid places fit every filter, and never change an order by price or by date of the inspection.
        $raised = $isEarly ? [] : $this->paid->raised();
        $tops = $isEarly ? [] : match ($filters->sort) {
            'new' => array_slice($engine->among($filters, $this->paid->boosted()), 0, $this->paid->most()),
            'featured' => $engine->among($filters, array_values(array_unique([...$this->paid->boosted(), ...$raised]))),
            'boosted' => $engine->among($filters, $raised === [] ? $this->paid->boosted() : $raised),
            default => [],
        };
        ['homes' => $homes, 'total' => $total] = $engine->page($filters, $tops);

        // No home has all of the wishes: show those that have some, the most first, and say so.
        if ($total === 0 && count($filters->features) > 1 && $filters->sort !== 'match' && ! $filters->some) {
            $near = $engine->page($filters->with(['some' => true]));

            if ($near['total'] > 0) {
                [$filters, $homes, $total, $tops] = [$filters->with(['some' => true]), $near['homes'], $near['total'], []];
            }
        }
        $featured = null;
        $here = PostgresEngine::onPage($filters, $tops);
        $homes = [...array_map(fn (array $one): array => in_array($one['id'], $raised, true) ? $one : [...$one, 'mark' => 'Boosted'], $this->lists->some($here)), ...$homes];
        // Featured stays with a home in every order, so it is said there too.
        $risen = $isEarly ? [] : $this->paid->risen(array_column($homes, 'id'));
        $homes = $risen === [] ? $homes : array_map(fn (array $one): array => in_array($one['id'], $risen, true) ? [...$one, 'mark' => 'Featured', 'large' => true] : $one, $homes);

        if ($filters->page === 1 && ! $isEarly) {
            $featured = $engine->among($filters, $this->paid->featured())[0] ?? null;
            preg_match('/bot|crawl|spider|slurp|preview|curl|wget|python|monitor/i', (string) $request->userAgent()) === 1 || $this->paid->shown($here, $featured);
        }

        $ids = array_column($homes, 'id');
        $homes = $this->wishes($homes, $filters->features, $engine);
        // Each home says when it opens for everyone.
        $days = $isEarly ? $this->early->days(array_column($homes, 'id')) : [];

        return Inertia::render('search/index', [
            // Homes that are not in this list yet: only a number, and the way to their own page.
            // What the agent shows as Coming soon stands here too, without the street and the price.
            'soon' => $isEarly || $filters->page > 1 || $filters->market !== 'buy' ? [] : $this->early->soon($user, $filters->places, 3),
            'early' => $this->features->enabled('early.on', $user) ? Cache::flexible('search:early', [300, 1800], fn (): int => count(app(PublicHomes::class)->allEarly(500))) : 0, 'keys' => count($mine), 'days' => (object) $days,
            'spots' => (object) $engine->spots($featured === null ? $ids : [...$ids, $featured]),
            'stars' => (object) $this->starsOf($engine, $homes), 'filters' => (object) $filters->toArray(), 'homes' => $homes, 'clocks' => (object) app(HomeOffers::class)->clocks(array_column($homes, 'id')), 'offering' => (object) app(HomeOffers::class)->among(array_column($homes, 'id')), 'featured' => $featured === null ? null : (($card = $this->lists->some([$featured])[0] ?? null) === null ? null : [...$card, 'mark' => 'Featured']), 'total' => $total, 'countTo' => SearchEngine::COUNT_TO, 'page' => $filters->page, 'perPage' => Filters::PAGE, 'unpriced' => $unpriced,
            'places' => array_map(fn (string $slug): array => ['slug' => $slug, 'label' => $names[$slug] ?? Str::upper($slug)], $filters->places),
            'name' => $filters->name(array_map(fn (string $slug): string => Str::before($names[$slug] ?? Str::upper($slug), ','), $filters->places), $school['name'] ?? null),
            'types' => ['residential' => Kind::Residential->categories(), 'land' => Kind::Land->categories(), 'rural' => Kind::Rural->categories(), 'commercial' => Kind::Commercial->categories(), 'business' => Kind::Business->categories(), 'holiday' => Kind::Holiday->categories()],
            'features' => Marks::NAMES, 'groups' => HomeFeatures::groups(), 'folders' => $user === null ? 0 : Folder::query()->openTo($user)->count(),
            'saved' => $user === null ? [] : DB::table('saved_homes')->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->where('saved_folders.user_id', $user->id)->whereIn('listing_id', array_column($homes, 'id'))->distinct()->pluck('listing_id'),
            // Known from the start, so the map opens in the right place without asking first.
            'banners' => $isEarly ? [] : app(SiteBanners::class)->forSearch(),
            'edges' => $map === null || $filters->box !== [] ? null : $this->mapEdges($filters, $engine),
            'map' => $map, 'plain' => $this->features->enabled('search.plain-words', $user), 'alerts' => $this->features->enabled('search.alerts', $user), 'often' => SavedSearch::OFTEN,
            'heard' => session('heard'), 'school' => $school === null ? null : ['name' => $school['name'], 'slug' => $school['slug'], 'zoned' => ($this->schools->reach($school['slug'])['zones'] ?? []) !== []],
        ]);
    }

    /** The usual homes, or the ones in Early Access that this person may open. */
    private function engine(Filters $filters, mixed $user): SearchEngine
    {
        return $filters->early ? $this->engine->early($this->early->open($user instanceof User ? $user : null)) : $this->engine;
    }

    /**
     * Which of the chosen features each home has, for the signs on its card.
     *
     * @param  list<array<string, mixed>>  $homes
     * @param  list<string>  $wishes
     * @return list<array<string, mixed>>
     */
    private function wishes(array $homes, array $wishes, SearchEngine $engine): array
    {
        if ($homes === [] || $wishes === []) {
            return $homes;
        }

        $has = $engine->has(array_column($homes, 'id'));

        return array_map(fn (array $home): array => [...$home, 'wishes' => array_values(array_intersect($wishes, $has[$home['id']] ?? []))], $homes);
    }

    /** All features of one home, for the window on its card. */
    public function has(Request $request, int $id): JsonResponse
    {
        $list = $this->engine(Filters::from($request->query()), $request->user())->has([$id])[$id] ?? abort(404);

        return response()->json(HomeFeatures::sort($list));
    }

    /** How many of the homes that fit have each feature. The other wishes do not count here, so a person sees what each one brings. */
    public function features(Request $request): JsonResponse
    {
        $filters = Filters::from($request->query());

        return response()->json((object) $this->engine($filters, $request->user())->features($filters->with(['features' => [], 'sort' => 'new', 'page' => 1])));
    }

    /** Up to four homes side by side. Everybody can open it, so it can be shared. */
    public function compare(Request $request): Response
    {
        $ids = array_slice(array_values(array_unique(array_map(intval(...), array_filter(explode(',', (string) $request->string('homes')->limit(80, '')), ctype_digit(...))))), 0, 4);
        $user = $request->user();
        $features = DB::table('search_homes')->whereIn('listing_id', $ids)->selectRaw('listing_id, to_jsonb(features) as list, floor')->get()->keyBy('listing_id');
        $homes = array_map(fn (array $home): array => [...$home, 'floor' => $features[$home['id']]->floor ?? null, 'groups' => HomeFeatures::sort(json_decode($features[$home['id']]->list ?? '[]', true, flags: JSON_THROW_ON_ERROR))], $this->lists->some($ids));

        return Inertia::render('search/compare', ['homes' => $homes, 'saved' => $user instanceof User ? DB::table('saved_homes')->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->where('saved_folders.user_id', $user->id)->whereIn('listing_id', $ids)->distinct()->pluck('listing_id') : []]);
    }

    public function words(Request $request, PlainWords $reader): RedirectResponse
    {
        abort_unless($this->features->enabled('search.plain-words', $request->user()), 404);
        $typed = $request->validate(['words' => ['required', 'string', 'max:300']])['words'];
        $read = $reader->read($typed, $this->features->enabled('search.ai', $request->user()));

        return redirect('/search?'.http_build_query($read['filters']->toArray()))->with('heard', ['typed' => $typed, 'left' => $read['left'], 'ai' => $read['ai']]);
    }

    public function pins(Request $request): JsonResponse
    {
        $box = array_map(floatval(...), explode(',', (string) $request->query('box')));
        abort_unless(count($box) === 4 && $box[0] < $box[2] && $box[1] < $box[3] && $box[0] >= -180 && $box[2] <= 180 && $box[1] >= -90 && $box[3] <= 90, 422);

        $filters = Filters::from($request->query());

        return response()->json($this->engine($filters, $request->user())->pins($filters, [$box[0], $box[1], $box[2], $box[3]]));
    }

    public function edges(Request $request): JsonResponse
    {
        // An empty answer from Laravel is an object, so "nowhere" is said with an empty list.
        $filters = Filters::from($request->query());

        return response()->json($this->mapEdges($filters, $this->engine($filters, $request->user())) ?? []);
    }

    /**
     * Where the map opens: around the homes of a chosen place, and around Geelong when nobody chose one.
     *
     * @return array{float, float, float, float}|null west, south, east, north
     */
    private function mapEdges(Filters $filters, SearchEngine $engine): ?array
    {
        return $filters->places === [] && $filters->school === null && $filters->area === [] && ! $filters->early ? self::GEELONG : $engine->edges($filters);
    }

    /** The few homes behind one marker. */
    public function near(Request $request): JsonResponse
    {
        $id = (int) $request->query('id');
        $box = array_map(floatval(...), explode(',', (string) $request->query('box')));
        abort_unless(count($box) === 4, 422);
        $filters = Filters::from($request->query());

        return response()->json($this->engine($filters, $request->user())->near($filters, $id, $box));
    }

    /**
     * What people say about the agent, on the large cards only.
     *
     * @param  list<array<string, mixed>>  $homes
     * @return array<int, array{average: float, count: int}> home => stars
     */
    private function starsOf(SearchEngine $engine, array $homes): array
    {
        $agents = $engine->agentsOf(array_column(array_filter($homes, fn (array $one): bool => ($one['large'] ?? false) === true), 'id'));
        $stars = $agents === [] ? [] : app(AgentStars::class)->of(array_values(array_unique($agents)));

        return array_filter(array_map(fn (int $agent): ?array => $stars[$agent] ?? null, $agents));
    }
}
