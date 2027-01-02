<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Adverts\Contracts\AdvertSpots;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Launch\Contracts\OldPages;
use App\Modules\Market\Contracts\SuburbFacts;
use App\Modules\People\Contracts\Field;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Modules\Reviews\Contracts\AgentStars;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Public pages of agents, agencies and suburbs. */
final class PeopleController
{
    public function __construct(private readonly PublicPeople $people, private readonly HomeLists $lists, private readonly PlaceFinder $places, private readonly Features $features, private readonly OldPages $old, private readonly AgentStars $stars) {}

    public function agent(Request $request, string $slug): Response|RedirectResponse
    {
        // A number alone is an address of the old website. The same number here is someone else.
        if (ctype_digit($slug)) {
            return redirect()->to($this->old->known("/agent/{$slug}") ?? '/agents', 301);
        }

        $id = (int) Str::afterLast($slug, '-');
        $agent = $this->people->agents([$id])[$id] ?? abort(404);

        if ($slug !== $agent['slug']) {
            return redirect()->to("/agent/{$agent['slug']}", 301);
        }

        $agency = $agent['agencyId'] === null ? null : ($this->people->agencies([$agent['agencyId']])[$agent['agencyId']] ?? null);

        $reviews = $this->stars->page($id, $request->user());

        return Inertia::render('site/agent', ['agent' => $agent, 'agency' => $agency, 'reviews' => $reviews, ...$this->homes($request, 'agent', $id)])
            ->withViewData(Seo::view($agent['name'].($agency === null ? '' : ", {$agency['name']}"), $agent['about'] ?? $agent['headline'] ?? "{$agent['name']} on Social Real Estate: homes for sale, for rent and sold.", "/agent/{$slug}", $agent['photo'], [
                ['@type' => 'ProfilePage', 'mainEntity' => ['@type' => 'Person', 'name' => $agent['name'], 'url' => url("/agent/{$slug}"), 'image' => $agent['photo'] === null ? null : url($agent['photo']), 'jobTitle' => 'Real estate agent', 'worksFor' => $agency === null ? null : ['@type' => 'RealEstateAgent', 'name' => $agency['name'], 'url' => url("/agency/{$agency['slug']}")]]],
                ...$reviews === null || $reviews['average'] === null ? [] : [['@type' => 'RealEstateAgent', 'name' => $agent['name'], 'url' => url("/agent/{$slug}"), 'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $reviews['average'], 'reviewCount' => $reviews['count'], 'bestRating' => 5, 'worstRating' => 1]]],
            ]));
    }

    public function agency(Request $request, string $slug): Response|RedirectResponse
    {
        // A number alone is an address of the old website. The same number here is someone else.
        if (ctype_digit($slug)) {
            return redirect()->to($this->old->known("/agency/{$slug}") ?? '/agents', 301);
        }

        $id = (int) Str::afterLast($slug, '-');
        $agency = $this->people->agencies([$id])[$id] ?? abort(404);

        if ($slug !== $agency['slug']) {
            return redirect()->to("/agency/{$agency['slug']}", 301);
        }

        return Inertia::render('site/agency', ['agency' => $agency, 'team' => $this->cards(array_slice($agency['people'], 0, 60)), ...$this->homes($request, 'agency', $id)])
            ->withViewData(Seo::view($agency['name'], $agency['about'] ?? "{$agency['name']} on Social Real Estate: its team, homes for sale, for rent and sold.", "/agency/{$slug}", $agency['logo'], [
                ['@type' => 'RealEstateAgent', 'name' => $agency['name'], 'url' => url("/agency/{$slug}"), 'logo' => $agency['logo'] === null ? null : url($agency['logo']), 'telephone' => $agency['phone'], 'address' => $agency['address'], 'sameAs' => $agency['website']],
            ]));
    }

    public function suburb(Request $request, AdvertSpots $adverts, SuburbFacts $facts, string $slug): Response
    {
        $suburb = $this->places->named([$slug])[$slug] ?? abort(404);
        $numbers = $this->lists->suburb($slug);
        $homes = $this->lists->inSuburb($slug, ['buy'], 8);
        $rentals = $this->lists->inSuburb($slug, ['rent'], 4);
        $sold = $this->lists->inSuburb($slug, ['sold'], 4);
        $say = fn (int $total, string $what): string => $total.' '.($total === 1 ? 'home' : 'homes')." {$what}";

        return Inertia::render('site/suburb', [
            'months' => app(PackageLife::class)->ownerMonths(),
            'suburb' => ['slug' => $slug, 'name' => $suburb->name, 'state' => $suburb->state, 'postcode' => $suburb->postcode], 'numbers' => $numbers, 'prices' => $facts->of($slug), 'mayAsk' => $this->features->enabled('market.range', $request->user()), 'homes' => $homes, 'rentals' => $rentals, 'sold' => $sold,
            'agents' => $this->cards($this->lists->agentsIn($slug, 6)), 'near' => array_map(fn (Suburb $one): array => ['slug' => $one->slug, 'name' => $one->name], $this->places->near($suburb, 8)), 'local' => $adverts->local($suburb->postcode),
            'saved' => $this->saved($request, [...$homes, ...$rentals, ...$sold]),
        ])->withViewData(Seo::view("{$suburb->name}, {$suburb->state} {$suburb->postcode}: homes and prices", "{$say($numbers['buy'], 'for sale')}, {$say($numbers['rent'], 'for rent')} and {$say($numbers['sold'], 'sold in the last year')} in {$suburb->label()} on Social Real Estate.", "/suburb/{$slug}", $homes[0]['photos'][0] ?? null,
            [Seo::crumbs([['Home', '/'], [$suburb->label(), "/suburb/{$slug}"]])], $homes !== [] || $rentals !== [] || $sold !== []));
    }

    public function agents(Request $request): Response
    {
        $words = trim((string) $request->string('q')->limit(80, ''));
        $slug = (string) $request->string('suburb')->limit(120, '');
        $suburb = $slug === '' ? null : ($this->places->named([$slug])[$slug] ?? null);
        $pick = fn (string $box, array $known): string => in_array($found = (string) $request->string($box), $known, true) ? $found : $known[0];
        $kind = $pick('show', ['sales', 'buyers', 'managers', 'agencies']);
        $order = $pick('order', ['new', 'old', 'a-z', 'z-a']);
        $field = Field::tryFrom((string) $request->string('field'));
        $cards = match (true) {
            $suburb !== null => $this->cards($field === null ? $this->lists->agentsIn($slug, 24) : array_slice($this->people->working($this->lists->agentsIn($slug, 500), $field), 0, 24)),
            $kind === 'agencies' => $this->agencyCards($this->people->browseAgencies($order, $words, 24, $field)),
            default => $this->cards($this->people->browse($kind, $order, $words, 24, $field)),
        };

        return Inertia::render('site/agents', ['months' => app(PackageLife::class)->ownerMonths(), 'words' => $words, 'kind' => $kind, 'order' => $order, 'field' => $field?->value, 'place' => $suburb === null ? null : $slug, 'suburb' => $suburb?->label(), 'agents' => $cards])
            ->withViewData(Seo::view($suburb === null ? 'Find an agent' : "Agents in {$suburb->name}", 'Find a real estate agent by name, agency or suburb.', $suburb === null ? '/agents' : "/agents?suburb={$slug}", list: $words === '' && $field === null));
    }

    /** Two to four agents or agencies side by side. The address holds them, so it can be sent to somebody. */
    public function compare(Request $request): Response|RedirectResponse
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map(intval(...), explode(',', is_string($ids = $request->query('ids')) ? mb_substr($ids, 0, 80) : ''))))), 0, 4);
        $isAgencies = $request->query('show') === 'agencies';
        $cards = $isAgencies ? $this->agencyCards($ids) : $this->cards($ids);

        if (count($cards) < 2) {
            return redirect()->to('/agents');
        }

        $people = $isAgencies ? [] : $this->people->agents($ids);
        $rows = array_map(function (array $card) use ($isAgencies, $people): array {
            $who = $isAgencies ? 'agency' : 'agent';
            $homes = [...$this->lists->of($who, $card['id'], ['buy', 'rent'], 3), ...$this->lists->of($who, $card['id'], ['sold', 'let'], 3)];

            return [...$card, 'about' => $people[$card['id']]['about'] ?? null, 'phone' => $people[$card['id']]['phone'] ?? null, 'since' => $people[$card['id']]['since'] ?? null, 'homes' => array_slice($homes, 0, 3), 'places' => array_slice(array_values(array_unique(array_filter(array_map(fn (array $home): string => trim((string) preg_replace('/^.*?,\\s*/', '', $home['address'])), $homes)))), 0, 4)];
        }, $cards);

        return Inertia::render('site/agents-compare', ['agencies' => $isAgencies, 'agents' => $rows])
            ->withViewData(Seo::view($isAgencies ? 'Compare agencies' : 'Compare agents', 'Real estate agents side by side.', '/agents/compare', list: false));
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>> in the order asked for
     */
    private function cards(array $ids): array
    {
        $agents = $this->people->agents($ids);
        $agencies = $this->people->agencies(array_values(array_unique(array_filter(array_column($agents, 'agencyId')))));
        $found = [];
        $isOn = $this->features->enabled('module.reviews', auth()->user());
        $stars = $this->stars->of($ids);

        foreach ($ids as $id) {
            if (isset($agents[$id])) {
                $one = $agents[$id];
                $found[] = ['id' => $id, ...$isOn ? ['stars' => $stars[$id] ?? null] : [], ...$this->work('agent', $id), 'name' => $one['name'], 'slug' => $one['slug'], 'photo' => $one['photo'], 'headline' => $one['headline'], 'worksIn' => array_map(fn (string $field): string => Field::from($field)->label(), $one['worksIn']), 'agency' => $agencies[$one['agencyId'] ?? 0]['name'] ?? null, 'colour' => $agencies[$one['agencyId'] ?? 0]['colour'] ?? null, 'logo' => $agencies[$one['agencyId'] ?? 0]['logo'] ?? null];
            }
        }

        return $found;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>> in the order asked for
     */
    private function agencyCards(array $ids): array
    {
        $agencies = $this->people->agencies($ids);

        return array_values(array_map(fn (int $id): array => [
            'id' => $id, ...$this->work('agency', $id), 'name' => $agencies[$id]['name'], 'slug' => $agencies[$id]['slug'], 'photo' => $agencies[$id]['logo'], 'headline' => $agencies[$id]['address'],
            'agency' => $agencies[$id]['name'], 'colour' => $agencies[$id]['colour'], 'logo' => $agencies[$id]['logo'], 'people' => count($agencies[$id]['people']),
        ], array_filter($ids, fn (int $id): bool => isset($agencies[$id]))));
    }

    /** @return array{live: int, sold: int, liveIn: int, soldIn: int, suburbs: int} */
    private function work(string $who, int $id): array
    {
        $counts = $this->lists->counts($who, $id);
        $reach = $this->lists->reach($who, $id);

        return ['live' => $counts['buy'] + $counts['rent'], 'sold' => $counts['sold'] + $counts['let'], 'liveIn' => $reach['now'], 'soldIn' => $reach['done'], 'suburbs' => $reach['all']];
    }

    /** @return array<string, mixed> */
    private function homes(Request $request, string $who, int $id): array
    {
        $now = $this->lists->of($who, $id, ['buy', 'rent'], 12);
        $done = $this->lists->of($who, $id, ['sold', 'let'], 8);

        return ['counts' => $this->lists->counts($who, $id), 'homes' => $now, 'done' => $done, 'saved' => $this->saved($request, [...$now, ...$done])];
    }

    /**
     * @param  list<array<string, mixed>>  $homes
     * @return list<int>
     */
    private function saved(Request $request, array $homes): array
    {
        $user = $request->user();

        return $user === null ? [] : $this->lists->savedBy((int) $user->getAuthIdentifier(), array_column($homes, 'id'));
    }
}
