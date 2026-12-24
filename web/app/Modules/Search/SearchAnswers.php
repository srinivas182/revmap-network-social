<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Search\Contracts\SearchEngine;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Answers\ProvidesAnswers;
use Illuminate\Support\Str;

/** Finds homes from a plain sentence, and says it aloud when something was left out. */
final readonly class SearchAnswers implements ProvidesAnswers
{
    private const MOST = 4;

    /** Sentences about these are not a search, even with "house" in them. */
    private const NOT = '/\b(cost|fees?|charge|packages?|advert\w*|commission|account|password|sign in|log ?in|crm|refund|invoice|credits?|(list|sell|rent out|promote) (my|a|an|our) \w+|alerts?|save|book|cancel|share|photos?|scam|fake|report)\b/';

    /** These words only add to the search before. */
    private const MORE = '/^(and|only|but|with|without|under|over|up to|cheap\w*|big\w*|same|what about|how about|or|now|just|also|make it|in|at least|\d)\b/';

    public function __construct(private PlainWords $reader, private SearchEngine $engine, private PlaceFinder $places) {}

    public function about(): string
    {
        return 'homes';
    }

    public function look(string $question, Asker $asker): ?Found
    {
        $text = Str::lower(trim($question));

        if (preg_match(self::NOT, $text) === 1) {
            return null;
        }

        ['filters' => $asked, 'left' => $left] = $this->reader->read($question);
        $new = $asked->toArray();
        $signs = count(array_diff_key($new, ['market' => 1, 'sort' => 1]));
        $adds = $asker->search !== [] && preg_match(self::MORE, $text) === 1;
        $sort = preg_match('/\bcheap\w*\b/', $text) === 1 ? ['sort' => 'low'] : [];
        $isAsked = preg_match('/^(what|how|why|who|when|can|could|do|does|is|will|should|where)\b/', $text) === 1;

        // "Someone sent me new bank details" has a word that listings use too. That alone is not a search.
        if (! $adds && array_diff_key($new, ['market' => 1, 'sort' => 1, 'words' => 1, 'features' => 1]) === [] && preg_match('/\b(find|show|search|looking for|homes?|houses?|property|properties|places?)\b/', $text) !== 1) {
            return null;
        }

        // "What does a house need?" is a question. "What 3 bed homes are in Lara?" is a search.
        if (! ($adds && ($signs > 0 || $sort !== [])) && ($signs === 0 || ($isAsked && $signs < 2)) || ($asker->home !== null && $signs < 2 && ! $adds)) {
            return null;
        }

        if ($adds) {
            unset($new['market']);
            $before = Filters::from($asker->search)->toArray();
            $new += ['features' => [], 'words' => []];
            $asked = Filters::from([...$before, ...$new, 'features' => [...(array) ($before['features'] ?? []), ...(array) $new['features']], 'words' => [...(array) ($before['words'] ?? []), ...(array) $new['words']]]);
        }

        $asked = $asked->with($sort);
        $total = $this->engine->count($asked);
        $left = array_values(array_diff($left, ['only', 'but', 'what', 'about', 'how', 'now', 'just', 'cheap', 'cheaper', 'cheapest', 'same', 'one', 'ones', 'there', 'any', 'you', 'can', 'give', 'which', 'make']));
        $points = $left === [] ? [] : ['I could not use: '.implode(', ', $left).'.'];
        [$shown, $out] = $total > 0 ? [$asked, null] : $this->closest($asked);

        if ($out === null) {
            $unpriced = $asked->hasPrice() ? $this->engine->count($asked->with(['unpriced' => true])) : 0;
            $unpriced > 0 && $points[] = "{$this->many($unpriced)} more ".($unpriced === 1 ? 'fits but gives' : 'fit but give').' no price.';
            $text = $total === 0 ? 'No home fits that today.' : ($total === 1 ? '1 home fits: ' : "{$this->many($total)} homes fit: ").$this->name($asked).'.';
        } else {
            $text = "No home fits all of that today. Without “{$out}”, these do.";
        }

        $address = '/search?'.http_build_query($shown->toArray());

        return new Found($text, $total > 0 || $adds || $signs > 1 ? 65 : 45, points: $points, homes: array_map(fn (array $one): array => ['photo' => $one['photos'][0] ?? null] + array_intersect_key($one, array_flip(['id', 'slug', 'address', 'price', 'beds', 'baths', 'cars', 'kind', 'statusLabel'])), array_slice($this->engine->find($shown), 0, self::MOST)),
            steps: [['kind' => 'link', 'label' => $total === 0 && $out === null ? 'Change the search' : 'See them all', 'href' => $address]], search: $asked->toArray());
    }

    /**
     * Takes one wish away at a time, the smallest first. It is always named, never dropped in silence.
     *
     * @return array{Filters, string|null}
     */
    private function closest(Filters $asked): array
    {
        $tries = [];

        foreach ($asked->words as $word) {
            $tries[$word] = ['words' => array_values(array_diff($asked->words, [$word]))];
        }

        foreach ($asked->features as $feature) {
            $tries[$feature] = ['features' => array_values(array_diff($asked->features, [$feature]))];
        }

        $asked->visits && $tries['open this week'] = ['visits' => null];
        $asked->land === null || $tries['land size'] = ['land' => null];
        $asked->cars === null || $tries["{$asked->cars} car spaces"] = ['cars' => null];
        $asked->baths === null || $tries["{$asked->baths} bathrooms"] = ['baths' => null];
        $asked->types === [] || $tries[implode(', ', $asked->types)] = ['types' => []];
        $asked->beds === null || $tries["{$asked->beds} bedrooms"] = ['beds' => null];
        $asked->hasPrice() && $tries['the price'] = ['min' => null, 'max' => null];

        foreach (array_slice($tries, 0, 8, true) as $name => $change) {
            $less = $asked->with($change);

            if ($this->engine->count($less) > 0) {
                return [$less, (string) $name];
            }
        }

        return [$asked, null];
    }

    private function name(Filters $asked): string
    {
        $names = $this->places->named($asked->places);

        return implode(', ', array_filter([$asked->name(array_map(fn (string $slug): string => isset($names[$slug]) ? $names[$slug]->name : Str::upper($slug), $asked->places)), ...array_map(Str::lower(...), $asked->features), ...array_map(fn (string $word): string => "mentions “{$word}”", $asked->words)]));
    }

    private function many(int $count): string
    {
        return $count > SearchEngine::COUNT_TO ? number_format(SearchEngine::COUNT_TO).'+' : number_format($count);
    }
}
