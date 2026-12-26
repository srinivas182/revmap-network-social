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
