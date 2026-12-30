<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Best;
use App\Platform\Answers\Fact;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Features;
use Illuminate\Support\Str;

/** The questions and answers page, and the numbers of a suburb. */
final readonly class SiteAnswers implements ProvidesAnswers
{
    public function __construct(private Pages $pages, private PlaceFinder $places, private HomeLists $homes, private Features $features, private AgentAnswers $agents) {}

    public function about(): string
    {
        return 'help';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        if (! $this->features->enabled('site.public', $asker->user)) {
            return null;
        }

        $first = $this->stranger(Str::lower($question));

        if ($first !== null) {
            return $first;
        }

        $agent = $asker->page === null ? null : $this->agents->look($question, $asker->page);

        if ($agent?->text !== null) {
            return $agent;
        }

        $suburb = $this->suburb(Str::lower($question));

        if ($suburb !== null) {
            return $suburb;
        }

        preg_match_all('/^### ([^\r\n]+)\R+(.+?)(?=^#{2,3} |\z)/ms', $this->pages->get(SitePage::Faqs)['body'], $parts, PREG_SET_ORDER);
        $best = Best::of($question, array_map(fn (array $one): Fact => new Fact(trim($one[1]), trim($one[2]), '/faqs'), $parts), 2);

        return $best === [] && $agent === null ? null : new Found(facts: [...($agent->facts ?? []), ...$best]);
    }

    /** What somebody asks who sees SRE for the first time. Fixed words, checked by a person, and never a promise of money. */
    private function stranger(string $text): ?Found
    {
        $has = fn (string $pattern): bool => preg_match("/{$pattern}/", $text) === 1;
        $link = fn (string $label, string $href): array => ['kind' => 'link', 'label' => $label, 'href' => $href];

        return match (true) {
            $has('^(is|are) (this|it|sre|social real estate|the site|this site|everything|joining)( all)? (really )?(free|for free)\b') || $has('^does (this|it|sre|joining) cost( me)?( anything| money)?( to join)?\??$') => new Found('It is free to look, to join, to save homes, to ask an agent and to share. Money is paid only for a package when a home is sold or let, for Early Access, and for adverts. You see each price before you pay.', 80, [new Fact('Prices', 'Every price, for everyone to read.', '/prices')], steps: [$link('See the prices', '/prices')]),
            $has('\bwho (can |will |could )?(see|sees|read|reads|get|gets|has|have)\b.*\b(my )?(phone|number|email|details|name|data|address)\b') || $has('\b(is|are) my (phone|number|email|details|data).*\b(safe|private|public|shown|sold)\b') => new Found('Nobody sees it on the site. When you ask about a home, or book a visit, the agent of that home gets your name and number, and only after you tick the box. SRE does not sell your details.', 80, [new Fact('Privacy Policy', 'What we keep, and why.', '/privacy-policy')], steps: [$link('Read the Privacy Policy', '/privacy-policy')]),
            $has('\bhow (do|can|could|would) (i|you|we|people|members|a member|someone) (earn|make|get) (any |some |the )?(money|paid|rewards?|cash|income)\b') || $has('\bhow does (sre|this|it|social real estate) (earn|make) (its )?money\b') => new Found('SRE lives from the package that is paid for a home, from Early Access and from adverts. A part of the package can go to members who shared the home, after it is sold and after SRE has checked it. Most shared homes bring nothing, so please do not count on it. Joining or inviting people never pays by itself.', 80, [new Fact('For socialisers', 'How sharing works.', '/for/socialisers')], steps: [$link('How sharing works', '/for/socialisers')]),
            default => null,
        };
    }

    private function suburb(string $text): ?Found
    {
        if (preg_match('/\b(?:prices?|cost|median|middle price|market|homes|rents?|like|about|suburb)\b.*?\b(?:in|of|for|is|about)\b ([a-z][a-z \'-]{2,40})\??$/', $text, $match) !== 1) {
            return null;
        }

        $words = explode(' ', trim(rtrim($match[1], '?')));
        $place = null;

        for ($length = min(4, count($words)); $length > 0 && $place === null; $length--) {
            $place = $this->places->called([implode(' ', array_slice($words, 0, $length))])[0] ?? null;
        }

        if ($place === null) {
            return null;
        }

        $now = $this->homes->suburb($place->slug);
        $points = [
            "{$now['buy']} ".Str::plural('home', $now['buy']).' for sale'.($now['asking'] === null ? '' : ', middle asking price $'.number_format($now['asking'])),
            "{$now['rent']} ".Str::plural('home', $now['rent']).' for rent'.($now['rentWeek'] === null ? '' : ', middle rent $'.number_format($now['rentWeek']).' a week'),
        ];

        if ($now['soldPrice'] !== null) {
            $points[] = 'Middle sold price here $'.number_format($now['soldPrice']);
        }

        return new Found("This is {$place->name} today, from the homes on this site.", 55, [new Fact($place->label(), implode('. ', $points), "/suburb/{$place->slug}")], $points, steps: [['kind' => 'link', 'label' => 'Open the suburb', 'href' => "/suburb/{$place->slug}"]]);
    }
}
