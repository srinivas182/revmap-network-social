<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Adverts\Contracts\SiteBanners;
use App\Modules\Integrations\Contracts\MapSource;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The page of a stay. Everyone may see it. */
final class StayController
{
    /** What makes somebody choose a home, the strongest first, with a few words that are true wherever it stands. */
    private const SPECIAL = [
        'Waterfront' => 'Right at the water', 'Beach access' => 'Walk to the sand', 'Ski-in and ski-out' => 'Out of the door onto the snow', 'Ocean view' => 'The sea from the home', 'Lake access' => 'Walk to the lake', 'Hot tub' => 'Warm in every season', 'Pool' => 'Jump in before breakfast',
        'Sauna' => 'Sit back and get warm', 'Mountain view' => 'Hills from the window', 'Lake view' => 'Water from the window', 'City skyline view' => 'Lights in the evening', 'Open fireplace' => 'For a cold evening', 'Fire pit' => 'Sit outside after dark', 'Pets allowed' => 'Bring the dog', 'Kayaks' => 'Ready for you', 'Bikes' => 'Ready for you',
        'Breakfast' => 'It is part of the stay', 'EV charger' => 'Charge at the home', 'Home theatre' => 'A film night', 'Pool table' => 'For a rainy day', 'BBQ grill' => 'Cook outside', 'Outdoor playground' => 'For the children', 'Garden view' => 'Green all around', 'Walk to shops' => 'No car needed', 'Gym' => 'Keep moving', 'Air conditioning' => 'Cool on a hot day', 'Self check-in' => 'Arrive when you like', 'Free parking' => 'At the home', 'Backyard' => 'Room to run', 'Wifi' => 'Stay in touch',
    ];

    /**
     * The owner pays for this page, so it shows other homes of this owner. Only when the chosen nights are gone, or there are
     * too many guests, it helps with homes near by.
     *
     * @return array{isFree: bool, stays: list<array<string, mixed>>}
     */
    private function others(Stay $stay, Trip $trip, Nights $nights, Finder $finder): array
    {
        $isGone = $trip->arrive !== null && $trip->leave !== null && (! $nights->isFree($stay, $trip->arrive, $trip->leave) || $trip->guests > (int) $stay->guests);
        $place = $isGone ? $finder->place($finder->slug($stay)) : null;
        $card = fn (Stay $one, ?int $price, bool $isWhole): array => ['slug' => $one->slug, 'name' => $one->name(), 'place' => "{$one->suburb} {$one->state}", 'photo' => $one->photos->first()?->url('s'), 'price' => $price, 'isWhole' => $isWhole];

        if ($place !== null) {
            $found = $finder->find($place, $trip, ['kind' => null, 'has' => [], 'most' => null, 'rooms' => null, 'sort' => 'best'])->reject(fn (array $one): bool => $one['stay']->id === $stay->id)->take(3);

            return ['isFree' => true, 'stays' => array_values($found->map(fn (array $one): array => $card($one['stay'], $one['price']['total'] ?? $one['from'], $one['price'] !== null))->all())];
        }

        return ['isFree' => false, 'stays' => array_values(Stay::query()->with('photos')->where(['user_id' => $stay->user_id, 'status' => 'live'])->whereKeyNot($stay->id)->orderByDesc('live_at')->orderBy('id')->limit(3)->get()->map(fn (Stay $one): array => $card($one, Price::from($one), false))->all())];
    }

    public function show(Request $request, MapSource $maps, CurrentRole $roles, Shown $shown, Nights $nights, OwnerStripe $stripe, Reviews $reviews, AdvertSpots $adverts, SiteBanners $banners, Finder $finder, string $slug): Response
    {
        $stay = Stay::query()->with(['photos', 'user'])->where('slug', $slug)->firstOrFail();
        $user = $request->user();
        $isMine = $user !== null && $user->id === $stay->user_id;
        $isStaff = $user !== null && $roles->get()?->role === Role::Admin;
        abort_unless($stay->status === 'live' || $isMine || ($isStaff && $stay->status !== 'draft'), 404);

        if ($stay->status === 'live' && ! $isMine && ! $isStaff && ! $request->session()->has("stay-seen.{$stay->id}") && ! $request->header('X-Inertia-Partial-Data')) {
            $request->session()->put("stay-seen.{$stay->id}", true);
            $shown->count($stay, 'seen');
        }

        $trip = Trip::from($request);
        $price = $trip->nights() === 0 ? null : Price::whole($stay, $trip->nights());
        $place = "{$stay->suburb} {$stay->state}";
        $first = $stay->photos->first();

        return Inertia::render('stays/show', [
            'stay' => [
                'id' => $stay->id, 'slug' => $stay->slug, 'name' => $stay->name(), 'place' => $place, 'kind' => $stay->kind, 'isRoom' => $stay->is_room, ...$stay->only(['about', 'guests', 'bedrooms', 'beds', 'baths', 'cars', 'bond', 'min_nights', 'asks_longer', 'pays', 'part', 'now_off', 'arrive', 'leave', 'house_rules', 'registration']),
                'from' => Price::from($stay), 'paysWords' => Lists::PAYS[$stay->pays] ?? null, 'cancelWords' => $stay->cancel === 'own' ? $stay->cancel_words : (Lists::CANCEL[$stay->cancel] ?? null),
                'site' => $this->site($stay), 'video' => $stay->video, 'tour' => $stay->tour, 'status' => $stay->status,
            ],
            'special' => $this->special($stay), 'features' => $this->features($stay),
            'photos' => $stay->photos->map->view()->values(), 'host' => $stay->user->firstName(),
            'trip' => $trip->view(), 'price' => $price, 'isFree' => $trip->arrive === null || $trip->leave === null || $nights->isFree($stay, $trip->arrive, $trip->leave), 'taken' => $nights->taken($stay), 'weekends' => $nights->weekends($stay),
            'adverts' => (object) ($stay->status === 'live' && $stay->postcode !== null ? $adverts->forStay($stay->postcode) : []), 'banners' => (object) $banners->forStay(),
            'others' => $this->others($stay, $trip, $nights, $finder),
            'map' => $maps->current(), 'near' => $stay->near_lat === null || $stay->near_lng === null ? null : ['lat' => (float) $stay->near_lat, 'lng' => (float) $stay->near_lng],
            'stars' => $reviews->stars([$stay->id])[$stay->id] ?? null, 'friends' => $reviews->friends($user, [$stay->id])[$stay->id] ?? [], 'signedIn' => $user !== null, 'whyReview' => Review::WHY,
            'reviews' => Review::open()->with('trip.guest')->where('stay_id', $stay->id)->orderByDesc('shown_at')->limit(30)->get()->map(fn (Review $one): array => ['id' => $one->id, 'name' => $one->trip->guest->firstName(), 'when' => $one->trip->leave->format('F Y'), 'stars' => $one->stars, 'words' => $one->words, 'answer' => $one->answer])->values(),
            'terms' => Terms::now('guest')['points'], 'wrong' => Report::WHY, 'canPay' => $price !== null && in_array($stay->pays, ['now', 'part'], true) && $stripe->isReady($stay->user_id), 'isMine' => $isMine, 'isStaff' => $isStaff,
        ])->withViewData(['seo' => [
            'title' => "{$stay->name()}, {$place}", 'description' => Str::limit(trim((string) preg_replace('/\s+/', ' ', "{$stay->kind} for {$stay->guests} guests in {$place}. {$stay->about}")), 158), 'url' => url("/stays/{$stay->slug}"),
            'picture' => $first === null ? url('/share-picture.jpg') : url($first->url('l')), 'list' => $stay->status === 'live',
            'data' => [['@context' => 'https://schema.org', '@type' => 'VacationRental', 'name' => $stay->name(), 'identifier' => "stay-{$stay->id}", 'url' => url("/stays/{$stay->slug}"), 'image' => $stay->photos->take(8)->map(fn (Photo $one): string => url($one->url('l')))->values()->all(), 'description' => (string) $stay->about,
                'address' => ['@type' => 'PostalAddress', 'addressLocality' => $stay->suburb, 'addressRegion' => $stay->state, 'postalCode' => $stay->postcode, 'addressCountry' => 'AU'], 'containsPlace' => ['@type' => 'Accommodation', 'occupancy' => ['@type' => 'QuantitativeValue', 'value' => $stay->guests], 'numberOfBedrooms' => $stay->bedrooms ?? 0]]],
        ]]);
    }

    /** On to the owner. We count it, and we send the guest only to a link that a person at SRE has seen. */
    public function go(Request $request, CurrentRole $roles, Shown $shown, string $slug): RedirectResponse
    {
        $stay = Stay::query()->where('slug', $slug)->where('status', 'live')->firstOrFail();
        $link = ($request->query('to') === 'pay' ? $stay->pay_link : $stay->site_link) ?? $stay->site_link ?? $stay->pay_link ?? abort(404);
        $user = $request->user();

        if (($user === null || ($user->id !== $stay->user_id && $roles->get()?->role !== Role::Admin)) && ! $request->session()->has("stay-went.{$stay->id}")) {
            $request->session()->put("stay-went.{$stay->id}", true);
            $shown->count($stay, 'went');
        }

        return redirect()->away($link)->withHeaders(['X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Cache-Control' => 'no-store']);
    }

    public function report(Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['why' => ['required', Rule::in(array_keys(Report::WHY))], 'words' => ['nullable', 'string', 'max:1000'], 'company_url' => ['nullable', 'string', 'max:200']], ['why.*' => 'Choose what is wrong.']);
        $stay = Stay::query()->where('status', 'live')->findOrFail($id);

        // Only a program fills the field that nobody sees. It hears the same answer.
        if (blank($input['company_url'] ?? null)) {
            Report::query()->create(['stay_id' => $stay->id, 'user_id' => $request->user()?->id, 'why' => $input['why'], 'words' => $input['words'] ?? null]);
        }

        return new JsonResponse(['ok' => true]);
    }

    /** The name of the site a guest goes to, so nobody is surprised by it. */
    private function site(Stay $stay): ?string
    {
        $host = parse_url((string) ($stay->site_link ?? $stay->pay_link), PHP_URL_HOST);

        return is_string($host) ? (string) preg_replace('/^www\./', '', $host) : null;
    }

    /** @return list<array{name: string, words: string}> */
    private function special(Stay $stay): array
    {
        $has = array_slice(array_intersect_key(self::SPECIAL, array_flip($stay->features)), 0, 4);

        return array_map(fn (string $name, string $words): array => ['name' => $name, 'words' => $words], array_keys($has), $has);
    }

    /** @return list<array{group: string, names: list<string>}> */
    private function features(Stay $stay): array
    {
        $groups = [];

        foreach (Lists::FEATURES as $group => $names) {
            $has = array_values(array_intersect($names, $stay->features));
            $has === [] || $groups[] = ['group' => $group, 'names' => $has];
        }

        return $groups;
    }
}
