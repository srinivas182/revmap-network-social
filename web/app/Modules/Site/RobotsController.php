<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Stays\Contracts\StayPages;
use App\Platform\Features\Features;
use Illuminate\Http\Response;

/** Files for search engines and AI assistants. */
final class RobotsController
{
    private const EACH = 20_000;

    public function __construct(private readonly Features $features) {}

    public function robots(): Response
    {
        // They fetch the picture of a link that somebody shares. They list nothing, so they may, also on a test server.
        $previews = ['User-agent: facebookexternalhit', 'User-agent: LinkedInBot', 'User-agent: Twitterbot', 'User-agent: WhatsApp', 'User-agent: TelegramBot', 'User-agent: Pinterestbot', 'User-agent: Slackbot-LinkExpanding', 'User-agent: Discordbot', 'Allow: /', ''];

        // Until the site opens, nothing is listed. A test server never is.
        $lines = $this->features->enabled('site.public', null) && ! $this->isTest()
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /dashboard', 'Disallow: /account', 'Disallow: /saved', 'Disallow: /s/', 'Disallow: /search', '', 'Sitemap: '.url('/sitemap.xml')]
            : ['User-agent: *', 'Disallow: /'];

        return $this->text(implode("\n", [...$previews, ...$lines])."\n");
    }

    private function isTest(): bool
    {
        return config('app.env') === 'staging';
    }

    public function llms(): Response
    {
        abort_if($this->isTest(), 404);

        return $this->text(implode("\n", [
            '# Social Real Estate', '', '> An Australian property site. Agents list homes for sale and rent, and people share them with people they know.', '',
            '## Pages', '- [Search]('.url('/search').'): homes to buy and rent', '- [Agents]('.url('/agents').'): find an agent by name or suburb', ...($this->features->enabled('billing.on') ? ['- [Prices]('.url('/prices').'): what it costs to list a home or show an advert, with GST'] : []), '- [Questions and answers]('.url('/faqs').')', '- [About]('.url('/about').')', '',
            '## Good to know', '- Each home has one page under /property, with its price, rooms, open times and agent.', '- Suburb numbers come only from homes on this site, and a middle price is shown only when 5 or more homes give one.', '- Boxes marked Advertisement are paid for by local businesses.', '',
        ]));
    }

    public function stays(StayPages $stays): Response
    {
        return $this->list($stays->all(self::EACH));
    }

    public function index(HomeLists $lists): Response
    {
        abort_if($this->isTest(), 404);
        $maps = ['/sitemaps/pages.xml', '/sitemaps/people.xml', ...($this->features->enabled('module.stays', null) ? ['/sitemaps/stays.xml'] : [])];

        for ($after = 0, $n = 0; $n < 500; $n++) {
            $some = $lists->map($after, self::EACH);

            if ($some === []) {
                break;
            }

            $maps[] = "/sitemaps/homes-{$after}.xml";
            $after = end($some)['id'];
        }

        return $this->xml('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', array_map(fn (string $one): string => '<sitemap><loc>'.url($one).'</loc></sitemap>', $maps)).'</sitemapindex>');
    }

    public function homes(HomeLists $lists, int $after): Response
    {
        return $this->list(array_map(fn (array $one): array => ["/property/{$one['slug']}", $one['at']], $lists->map($after, self::EACH)));
    }

    public function pages(HomeLists $lists): Response
    {
        $paths = ['/', '/agents', ...($this->features->enabled('billing.on') ? ['/prices'] : []), ...array_map(fn (string $who): string => "/for/{$who}", array_diff(FrontController::PEOPLE, $this->features->enabled('module.stays') ? [] : ['stays'])), ...array_map(fn (SitePage $one): string => "/{$one->value}", SitePage::cases()), ...array_map(fn (array $one): string => "/suburb/{$one['slug']}", $lists->suburbs(self::EACH))];

        return $this->list(array_map(fn (string $path): array => [$path, null], $paths));
    }

    public function people(PublicPeople $people): Response
    {
        $paths = [];

        foreach (array_chunk($people->agentsAfter(0, self::EACH), 1000) as $some) {
            array_push($paths, ...array_map(fn (array $one): array => ["/agent/{$one['slug']}", null], array_values($people->agents($some))));
        }

        foreach (array_chunk($people->agenciesAfter(0, self::EACH), 1000) as $some) {
            array_push($paths, ...array_map(fn (array $one): array => ["/agency/{$one['slug']}", null], array_values($people->agencies($some))));
        }

        return $this->list($paths);
    }

    /** @param list<array{0: string, 1: string|null}> $paths */
    private function list(array $paths): Response
    {
        return $this->xml('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', array_map(fn (array $one): string => '<url><loc>'.e(url($one[0])).'</loc>'.($one[1] === null ? '' : "<lastmod>{$one[1]}</lastmod>").'</url>', $paths)).'</urlset>');
    }

    private function xml(string $inside): Response
    {
        return new Response('<?xml version="1.0" encoding="UTF-8"?>'.$inside, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function text(string $text): Response
    {
        return new Response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
