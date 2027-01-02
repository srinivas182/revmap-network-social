<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Billing\Contracts\HomePrices;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Features;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** The front page, and the pages that explain Social Real Estate. */
final class FrontController
{
    public const PEOPLE = ['agents', 'buyers', 'community', 'sellers', 'socialisers', 'stays'];

    /** The price of the home in our example. */
    private const EXAMPLE = 750_000;

    public function __construct(private readonly Features $features) {}

    public function home(Request $request, HomeLists $lists): Response
    {
        if (! $this->features->enabled('site.public', $request->user())) {
            return Inertia::render('welcome');
        }

        $homes = Cache::remember('site.newest', 60, fn (): array => $lists->newest(8));

        return Inertia::render('site/home', [
            'stays' => $this->features->enabled('module.stays', $request->user()),
            'homes' => $homes, 'saved' => $this->saved($request, $lists, $homes), 'art' => is_file(public_path('brand/home/agents.webp')), 'search' => $this->features->enabled('search.site', $request->user()), 'plain' => $this->features->enabled('search.plain-words', $request->user()),
            'suburbs' => Cache::remember('site.suburbs', 600, fn (): array => $this->suburbs($lists)),
        ])->withViewData(Seo::view('Social Real Estate', 'Homes to buy and rent across Australia, shared by word of mouth. Find a home, sell one, or help your community group earn.', '/', data: [
            ['@type' => 'Organization', '@id' => url('/').'#us', 'name' => 'Social Real Estate', 'url' => url('/'), 'logo' => url('/brand/logo.webp')],
            ['@type' => 'WebSite', 'name' => 'Social Real Estate', 'url' => url('/'), 'publisher' => ['@id' => url('/').'#us']],
        ]));
    }

    public function people(string $who): Response
    {
        $hasStays = $this->features->enabled('module.stays', auth()->user());
        abort_if($who === 'stays' && ! $hasStays, 404);
        $costs = $who === 'sellers' ? app(HomePrices::class)->forSale('residential', self::EXAMPLE) : [];

        return Inertia::render('site/people', ['stays' => $hasStays, 'who' => $who, 'prices' => $costs === [] ? null : ['price' => self::EXAMPLE, 'packages' => array_map(fn (array $one): array => ['name' => $one['name'], 'now' => $one['now'], 'full' => $one['full']], $costs)], 'months' => app(PackageLife::class)->ownerMonths(), 'alone' => $this->features->enabled('sellers.alone', auth()->user()) && $this->features->enabled('module.sellers', auth()->user()), 'art' => is_file(public_path("brand/home/{$who}.webp"))])
            ->withViewData(Seo::view('Social Real Estate for '.$who, ['agents' => 'More people see your listings, because local people share them. Connect your CRM and your homes come by themselves.', 'buyers' => 'Search the way you talk, save homes with your family, and hear first when the right one comes.', 'community' => 'Turn your club, school or charity into a fundraising network, by sharing homes with people you know.', 'sellers' => 'Reach buyers through the people who know them, and see how your home is doing.', 'socialisers' => 'Share homes with people you know, and see who opened your link.', 'stays' => 'Holiday homes across Australia, straight from the owner. Guests pay the owner, and owners pay a fixed price a week and no commission.'][$who], "/for/{$who}"));
    }

    public function page(Pages $pages, string $page): Response
    {
        $which = SitePage::from($page);
        $words = $pages->get($which);

        return Inertia::render('site/page', ['title' => $words['title'], 'html' => $pages->html($words['body']), 'folds' => $which === SitePage::Faqs, 'changedAt' => $which->isLegal() ? $words['changedAt'] : null, 'asks' => $which === SitePage::Contact && $this->features->enabled('support.on', auth()->user())])
            ->withViewData(Seo::view($words['title'], strip_tags($pages->html($words['body'])), "/{$page}"));
    }

    /**
     * @param  list<array<string, mixed>>  $homes
     * @return list<int>
     */
    private function saved(Request $request, HomeLists $lists, array $homes): array
    {
        $user = $request->user();

        return $user === null ? [] : $lists->savedBy((int) $user->getAuthIdentifier(), array_column($homes, 'id'));
    }

    /** @return list<array{slug: string, name: string, homes: int}> */
    private function suburbs(HomeLists $lists): array
    {
        $found = $lists->suburbs(12);
        $names = app(PlaceFinder::class)->named(array_column($found, 'slug'));

        return array_values(array_map(fn (array $one): array => ['slug' => $one['slug'], 'name' => $names[$one['slug']]->name, 'homes' => $one['homes']], array_filter($found, fn (array $one): bool => isset($names[$one['slug']]))));
    }
}
