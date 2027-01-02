<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Adverts\Contracts\SiteBanners;
use App\Modules\Billing\Contracts\PackagePrices;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Groups\Contracts\HomeGifts;
use App\Modules\Inspections\Contracts\Viewing;
use App\Modules\Integrations\Contracts\MapSource;
use App\Modules\Launch\Contracts\OldPages;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Schools;
use App\Modules\Rentals\Contracts\Renting;
use App\Modules\Reviews\Contracts\AgentStars;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyController
{
    public function __construct(private readonly PublicHomes $homes, private readonly HomeLists $lists, private readonly PublicPeople $people, private readonly Features $features, private readonly OldPages $old, private readonly PackagePrices $packages) {}

    public function show(Request $request, MapSource $maps, AdvertSpots $adverts, SiteBanners $banners, Schools $schools, PlaceFinder $places, Viewing $viewing, HomeViews $views, HomeGifts $gifts, HomeOffers $offers, Renting $renting, EarlyHomes $early, AgentStars $stars, string $slug): Response|RedirectResponse
    {
        $id = (int) Str::afterLast($slug, '-');
        $home = $this->homes->find($id);
        $page = $home === null ? null : $this->homes->page($id);

        // The old website had addresses of this shape too, also ones that end in a number.
        if (($page === null || $slug !== $page['slug']) && ($to = $this->old->known("/property/{$slug}")) !== null && $to !== "/property/{$slug}") {
            return redirect()->to($to, 301);
        }

        if ($home === null || $page === null) {
            $closed = $early->closed($id);

            return $closed === null ? $this->gone($slug) : Inertia::render('site/early', ['home' => $closed, 'signedIn' => $request->user() !== null])->withViewData(Seo::view('A home in Early Access', 'Members see it now. It opens for everyone soon.', '/early', list: false));
        }

        $isEarly = $home->status === 'early_access';

        // One home has one address, also after its street or suburb was corrected.
        if ($slug !== $page['slug']) {
            // What came with the address goes along, such as who shared it.
            $more = request()->getQueryString();

            return redirect()->to("/property/{$page['slug']}".($more === null ? '' : "?{$more}"), 301);
        }

        $visitor = $request->cookie('sre_visitor');
        preg_match('/bot|crawl|spider|slurp|preview|curl|wget|python|headless|monitor/i', (string) $request->userAgent()) === 1 || in_array($request->user()?->getAuthIdentifier(), array_filter([$home->agentId, $home->ownerId]), true) || $views->seen($id, is_string($visitor) ? $visitor : $request->ip().$request->userAgent());
        $agent = $home->agentId === null ? null : ($this->people->agents([$home->agentId])[$home->agentId] ?? null);
        $agency = $home->agencyId === null ? null : ($this->people->agencies([$home->agencyId])[$home->agencyId] ?? null);
        // A Basic package: two photos and the facts, and nothing about who sells it (Wes, 2 January 2027). Questions still reach the agent.
        $isBasic = $this->packages->isBasic($id);
        $card = $home->card;

        if ($isBasic) {
            [$agent, $agency] = [null, null];
            $card = [...$card, 'agency' => 'Social Real Estate', 'agencyLogo' => null, 'colour' => null, 'agent' => null, 'agentPhoto' => null, 'photos' => array_slice((array) $card['photos'], 0, PackagePrices::BASIC_PHOTOS)];
            $page = [...$page, 'media' => array_slice(array_values(array_filter($page['media'], fn (array $one): bool => $one['kind'] === 'photo')), 0, PackagePrices::BASIC_PHOTOS), 'video' => null, 'tour' => null, 'phone' => null];
        }

        $place = $this->lists->place($id);
        $area = $place === null ? $this->lists->area($id) : null;
        $map = ($place !== null || $area !== null) && $this->features->enabled('search.map', $request->user()) ? $maps->current() : null;
        $video = Player::from($page['video']);
        $tour = Player::from($page['tour']);
        $more = $home->agencyId === null || $isBasic ? [] : $this->lists->of('agency', $home->agencyId, ['buy', 'rent'], 4, $id);
        $similar = array_values(array_filter($this->lists->like($id, 8), fn (array $one): bool => ! in_array($one['id'], array_column($more, 'id'), true)));
        $similar = array_slice($similar, 0, 4);
        $user = $request->user();
        $theirs = $stars->of($home->withAgents);
        $may = $viewing->offers($user, $id);
        $planned = $may['soon'] ? 0 : count($page['visits']);
        // The times are asked for with a press, by someone who is signed in.
        $page['visits'] = $may['hidden'] ? [] : $page['visits'];

        return Inertia::render('site/property', [
            'home' => $card, 'isBasic' => $isBasic, 'market' => $home->market, 'costs' => $page['costs'] && ($agent['showsCosts'] ?? true) && $home->market === 'buy' && in_array($home->kind, ['residential', 'rural'], true), 'page' => [...$page, 'video' => $video, 'tour' => $tour, 'phone' => $agent['phone'] ?? $page['phone'] ?? $agency['phone'] ?? null],
            'agent' => $agent, 'agency' => $agency, 'place' => $place, 'area' => $area, 'map' => $map, 'schools' => $place === null || $isBasic ? ['zoned' => [], 'near' => []] : ['zoned' => $schools->zonedFor($place['lat'], $place['lng']), 'near' => $schools->near($place['lat'], $place['lng'])],
            'suburb' => ['slug' => $places->slug($home->suburb, $home->state, $home->postcode), 'name' => $home->suburb, 'state' => $home->state],
            'others' => array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'slug' => $one['slug'], 'photo' => $one['photo'], 'stars' => $theirs[$one['id']] ?? null], $isBasic ? [] : $this->people->agents($home->withAgents))),
            'stars' => $home->agentId !== null && ! $isBasic && $this->features->enabled('module.reviews', $user) ? ['of' => $stars->of([$home->agentId])[$home->agentId] ?? null] : null, 'early' => $isEarly ? $early->opens($id) : null, 'guest' => $isEarly ? $early->guest($id, $user) : null, 'gift' => $gifts->of($id), 'offers' => $offers->of($id, $user?->id), 'rent' => $renting->takes($id, $user), 'viewing' => [...$may, 'planned' => $planned], 'adverts' => (object) $adverts->forPage($home->postcode), 'banners' => (object) ($isEarly ? [] : $banners->forHome()), 'more' => $more, 'similar' => $similar, 'alerts' => $this->features->enabled('search.alerts', $user),
            'saved' => $user === null ? [] : $this->lists->savedBy((int) $user->getAuthIdentifier(), [$id, ...array_column($more, 'id'), ...array_column($similar, 'id')]),
        ])->withViewData($isEarly ? Seo::view('A home in Early Access', 'Members see it now. It opens for everyone soon.', '/early', list: false) : $this->seo($isBasic ? $home->with($card) : $home, $page, $agent, $agency, $place));
    }

    /** A home that was here and has gone. Search engines are told, and people get homes nearby. */
    private function gone(string $slug): Response
    {
        $words = Str::headline(Str::beforeLast($slug, '-'));

        return Inertia::render('site/gone', ['alerts' => $this->features->enabled('search.alerts', auth()->user()), 'name' => $words, 'homes' => $this->lists->newest(4)])->withViewData(Seo::view('This home is no longer here', 'See other homes.', '/', list: false));
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array<string, mixed>|null  $agent
     * @param  array<string, mixed>|null  $agency
     * @param  array{lat: float, lng: float}|null  $place
     * @return array{seo: array<string, mixed>}
     */
    private function seo(PublicHome $home, array $page, ?array $agent, ?array $agency, ?array $place): array
    {
        $card = $home->card;
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->baths ? "{$home->baths} bath" : null, $home->cars ? "{$home->cars} car" : null]));
        $title = "{$card['address']}, ".['buy' => 'for sale', 'rent' => 'for rent', 'sold' => 'sold', 'let' => 'let'][$home->market];
        // The agent may hide the price and still let search use it. It is written here only when the page shows it.
        $price = $home->price !== null && in_array($home->market, ['buy', 'sold'], true) && str_contains((string) $card['price'], number_format($home->price)) ? $home->price : null;
        $pictures = array_values(array_map(url(...), array_slice($card['photos'], 0, 6)));

        return Seo::view($title, implode('. ', array_filter(["{$home->category} in {$home->suburb}", $rooms, $card['price'], $home->words])), "/property/{$page['slug']}", $card['photos'][0] ?? null, [
            [
                '@type' => 'RealEstateListing', 'name' => $title, 'url' => url("/property/{$page['slug']}"), 'datePosted' => $page['published'], 'dateModified' => $page['changed'], 'image' => $pictures, 'description' => Str::limit($home->words, 500),
                'offers' => $price === null ? null : ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'AUD', 'availability' => 'https://schema.org/'.($home->market === 'sold' ? 'SoldOut' : 'InStock')],
                'about' => [
                    '@type' => $home->kind === 'residential' ? 'House' : 'Place', 'address' => ['@type' => 'PostalAddress', 'streetAddress' => $home->street === null ? null : trim("{$home->unit}".($home->unit ? '/' : '')."{$home->number} {$home->street}"), 'addressLocality' => $home->suburb, 'addressRegion' => $home->state, 'postalCode' => $home->postcode, 'addressCountry' => 'AU'],
                    ...($home->kind === 'residential' ? ['numberOfBedrooms' => $home->beds, 'numberOfBathroomsTotal' => $home->baths] : []), 'geo' => $place === null ? null : ['@type' => 'GeoCoordinates', 'latitude' => $place['lat'], 'longitude' => $place['lng']],
                ],
                'provider' => $agency === null ? null : ['@type' => 'RealEstateAgent', 'name' => $agency['name'], 'url' => url("/agency/{$agency['slug']}"), 'employee' => $agent === null ? null : ['@type' => 'Person', 'name' => $agent['name'], 'url' => url("/agent/{$agent['slug']}")]],
            ],
            Seo::crumbs([['Home', '/'], [$home->suburb, '/suburb/'.app(PlaceFinder::class)->slug($home->suburb, $home->state, $home->postcode)], [(string) $card['address'], "/property/{$page['slug']}"]]),
        ]);
    }
}
