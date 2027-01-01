<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Adverts\Contracts\SiteBanners;
use App\Modules\Integrations\Contracts\MapSource;
use App\Platform\Features\Features;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Search for a stay. Homes for sale or rent never stand here, and stays never stand there. */
final class SearchController
{
    private const EACH = 24;

    public const SORTS = ['best', 'low', 'high', 'new'];

    /** What people ask for most, one press away. */
    private const QUICK = ['Beach access', 'Pool', 'Pets allowed', 'Hot tub', 'Open fireplace', 'Waterfront', 'Ocean view', 'Air conditioning'];

    public function __invoke(Request $request, Finder $finder, Nights $nights, MapSource $maps, Reviews $reviews, Features $features, AdvertSpots $adverts, SiteBanners $banners): Response
    {
        $trip = Trip::from($request);
        $word = fn (string $name): ?string => is_string($value = $request->query($name)) && $value !== '' ? $value : null;
        $number = fn (string $name, int $most): ?int => ctype_digit((string) $word($name)) ? min($most, (int) $word($name)) : null;
        $has = $request->query('has');
        $place = $finder->place(preg_match('/^[a-z0-9-]{1,160}$/', (string) $word('place')) === 1 ? $word('place') : null);
        $wish = [
            'kind' => in_array($word('kind'), Lists::KINDS, true) ? $word('kind') : null, 'has' => array_slice(array_values(array_intersect(Lists::features(), is_array($has) ? array_filter($has, is_string(...)) : [])), 0, 15),
            'most' => $number('most', 100_000) ?: null, 'rooms' => $number('rooms', 20) ?: null, 'sort' => in_array($word('sort'), self::SORTS, true) ? (string) $word('sort') : 'best',
        ];
        $all = $finder->find($place, $trip, $wish);
        $pages = max(1, (int) ceil($all->count() / self::EACH));
        $page = max(1, min($pages, $number('page', 1000) ?? 1));
        $some = $all->forPage($page, self::EACH)->values();
        // Nights around the days somebody chose, so they see whether a day earlier or later is free.
        $first = $trip->arrive?->subDays(2)->max(Nights::today());
        $taken = $first === null ? [] : $nights->table(array_values($some->map(fn (array $one): int => $one['stay']->id)->all()), $first, 8);
        $ids = array_values($some->map(fn (array $one): int => $one['stay']->id)->all());
        [$stars, $friends] = [$reviews->stars($ids), $reviews->friends($request->user(), $ids)];
        $named = $place === null ? null : ['slug' => $place->slug, 'name' => "{$place->name} {$place->state}", 'label' => $place->label()];
        $title = $named === null ? 'Stays in Australia' : "Stays in {$named['name']}";

        return Inertia::render('stays/search', [
            'stays' => $some->map(fn (array $one, int $at): array => [
                'id' => $one['stay']->id, 'slug' => $one['stay']->slug, 'number' => ($page - 1) * self::EACH + $at + 1, 'name' => $one['stay']->name(), 'place' => "{$one['stay']->suburb} {$one['stay']->state}", 'away' => $one['away'], 'photos' => $one['stay']->photos->take(4)->map(fn (Photo $photo): string => $photo->url('l'))->values(),
                'stars' => $stars[$one['stay']->id] ?? null, 'friends' => $friends[$one['stay']->id] ?? [], 'isFeatured' => $one['stay']->isFeatured(), 'guests' => $one['stay']->guests, 'bedrooms' => $one['stay']->bedrooms, 'kind' => $one['stay']->kind, 'has' => array_slice(array_values(array_intersect(self::QUICK, $one['stay']->features)), 0, 3),
                'total' => $one['price']['total'] ?? null, 'from' => $one['from'], 'taken' => array_keys($taken[$one['stay']->id] ?? []),
                'near' => $one['stay']->near_lat === null || $one['stay']->near_lng === null ? null : [(float) $one['stay']->near_lng, (float) $one['stay']->near_lat],
            ]),
            'count' => $all->count(), 'page' => $page, 'pages' => $pages, 'place' => $named, 'trip' => $trip->view(), 'wish' => $wish, 'firstDot' => $first?->toDateString(),
            'quick' => self::QUICK, 'kinds' => Lists::KINDS, 'features' => Lists::FEATURES, 'advert' => $place === null ? null : $adverts->forStaySearch($place->postcode), 'banners' => $banners->forStaySearch(), 'heard' => $request->session()->get('stayWords'), 'mayAsk' => $features->enabled('search.plain-words', $request->user()), 'towns' => $finder->towns(), 'map' => $maps->current(),
        ])->withViewData(['seo' => ['title' => $title, 'description' => 'Holiday homes with the whole price, and real free days. Book with the owner, without a fee from us.', 'url' => url('/stays'.($named === null ? '' : "?place={$named['slug']}")), 'picture' => url('/share-picture.jpg'), 'list' => $trip->nights() === 0 && $wish['has'] === [] && $page === 1, 'data' => []]]);
    }
}
