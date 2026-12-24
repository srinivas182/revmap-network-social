<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Places\Contracts\PlaceFinder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Turns "3 bed near the beach under $900k with a shed" into filters. Rules do the
 * work, so the same words always give the same filters. AI may only add to what is
 * left, and whatever nobody understood is shown, never hidden.
 */
final class PlainWords
{
    private const NUMBERS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10];

    private const TYPES = [
        'House' => 'houses?', 'Unit' => 'units?', 'Apartment' => 'apartments?', 'Townhouse' => 'town ?houses?', 'Villa' => 'villas?', 'Duplex' => 'duplex(?:es)?', 'Terrace' => 'terrace(?:d house|s)?', 'Studio' => 'studios?', 'Flat' => 'flats?', 'Acreage' => 'acreages?',
        'Retirement' => 'retirement(?: village| living)?', 'Residential land' => '(?:vacant |residential )?(?:land|blocks?)', 'Lifestyle' => '(?:lifestyle|hobby farms?)', 'Offices' => 'offices? (?:space|to rent|for lease|for rent)',
    ];

    private const KINDS = ['rural' => 'farms?|rural', 'commercial' => 'commercial(?: property)?|shops? to (?:rent|lease)', 'business' => 'business(?:es)? for sale'];

    private const FEATURES = [
        'Pool' => '(?:swimming )?pools?', 'Shed' => 'sheds?', 'Solar panels' => 'solar(?: panels?| power)?', 'Study' => '(?:study|home office)', 'Air conditioning' => '(?:air ?con(?:ditioning|ditioned)?|ac)', 'Fireplace' => '(?:fire ?places?|wood ?fire)', 'Pets allowed' => '(?:pets?(?: friendly| allowed| ok)?|dogs?|cats?)',
        'Balcony' => 'balcon(?:y|ies)', 'Ensuite' => 'en ?suites?', 'Dishwasher' => 'dish ?washer', 'Built-in robes' => '(?:built ?in robes?|birs?)', 'Fenced yard' => '(?:fenced(?: yard| garden)?|fully fenced)', 'Outdoor entertaining' => '(?:outdoor entertaining|alfresco)', 'Garage' => 'garages?', 'Heating' => 'heating', 'Second living area' => '(?:second|2nd) living(?: area| room)?',
    ];

    /** Things a buyer wants that we can only find in the words of the listing. */
    private const MENTIONS = ['beach', 'ocean', 'river', 'lake', 'water views', 'views', 'park', 'school', 'station', 'train', 'hospital', 'shops', 'garden', 'renovated', 'new', 'quiet', 'corner block', 'granny flat', 'single level', 'high ceilings', 'north facing', 'cafes', 'golf'];

    private const SMALL = ['a', 'an', 'the', 'and', 'or', 'with', 'in', 'near', 'close', 'to', 'by', 'at', 'on', 'of', 'for', 'from', 'my', 'me', 'i', 'we', 'want', 'need', 'looking', 'find', 'show', 'please', 'home', 'homes', 'property', 'properties', 'place', 'places', 'that', 'has', 'have', 'is', 'are', 'some', 'something', 'around', 'within', 'us', 'our', 'family', 'would', 'like', 'also', 'it', 'be', 'must', 'sale', 'buy', 'budget', 'price', 'priced', 'suburb', 'big', 'nice', 'good', 'area'];

    private const AI_RULES = 'You help an Australian property search. The facts are words that a rule-based reader did not understand, and the whole request. Answer with one JSON object and nothing else. Allowed keys: "features" (list, only from: Pool, Shed, Solar panels, Study, Air conditioning, Fireplace, Pets allowed, Balcony, Ensuite, Dishwasher, Built-in robes, Fenced yard, Outdoor entertaining, Garage, Heating, Second living area), '
        .'"types" (list, only from: House, Unit, Apartment, Townhouse, Villa, Duplex, Terrace, Studio, Flat, Acreage), "words" (list of at most 2 plain words that a matching listing would very likely contain), "beds", "baths", "cars" (whole numbers). Leave out anything you are not sure of. Never add a price, a place, or anything about who lives in an area. An empty object is a good answer.';

    private string $text = '';

    public function __construct(private readonly PlaceFinder $places, private readonly AiDesk $desk) {}

    /** @return array{filters: Filters, left: list<string>, ai: bool} */
    public function read(string $typed, bool $mayUseAi = false): array
    {
        $this->text = ' '.trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9$.,+\/ -]+/', ' ', str_replace("'", '', Str::lower(Str::ascii(mb_substr($typed, 0, 300))))))).' ';
        $found = ['market' => $this->market()];
        $found['not'] = $this->without();
        $found += $this->rooms() + $this->land() + $this->money($found['market']);
        $found['types'] = $this->types(self::TYPES);
        $found['kinds'] = $this->types(self::KINDS);
        $found['features'] = $this->types(self::FEATURES);
        $found['visits'] = $this->take('(?:open|inspections?)(?: homes?| times?)?(?: this)?(?: saturday| sunday| weekend| week)') !== null;
        // Places before mentions: Ocean Grove is a suburb, not a wish to live near an ocean.
        $found['places'] = $this->suburbs();
        $found['words'] = $this->mentions();
        $left = $this->left();
        $ai = false;

        if ($left !== [] && $mayUseAi && ($more = $this->ask($typed, $left)) !== null) {
            $text = fn (string $key): array => array_values(array_filter((array) ($more[$key] ?? []), is_string(...)));
            $found['features'] = [...$found['features'], ...array_intersect($text('features'), array_keys(self::FEATURES))];
            $found['types'] = [...$found['types'], ...$text('types')];
            $found['words'] = [...$found['words'], ...$text('words')];

            foreach (['beds', 'baths', 'cars'] as $key) {
                $found[$key] ??= is_int($more[$key] ?? null) ? $more[$key] : null;
            }

            $ai = array_filter($more) !== [];
        }

        return ['filters' => Filters::from($found), 'left' => $left, 'ai' => $ai];
    }

    private function market(): string
    {
        return match (true) {
            $this->take('(?:recently )?sold(?: prices?)?') !== null => 'sold',
            $this->take('(?:to|for) (?:rent|lease)|rentals?|renting|rent|lease') !== null => 'rent',
            default => $this->take('(?:for sale|to buy|buying)') === null && preg_match('/(?:per week|a week|\/ ?w(?:ee)?k|pw)\b/', $this->text) === 1 ? 'rent' : 'buy',
        };
    }

    /** @return list<string> */
    private function without(): array
    {
        $any = '(?:'.implode('|', self::TYPES).')';
        $found = [];

        // "no units", "not a unit", and "no apartments or units" in one go.
        while (($match = $this->take("(?:not|no|without|except|excluding|exclude)(?: an?| any)? ({$any}(?:(?: or|,| nor)(?: an?| any)? {$any})*)")) !== null) {
            foreach (self::TYPES as $type => $words) {
                if (preg_match("/(?<=^| ){$words}(?= |,|$)/", $match[1]) === 1) {
                    $found[] = $type;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /** @return array<string, int|null> */
    private function rooms(): array
    {
        $number = '(\d{1,2}|'.implode('|', array_keys(self::NUMBERS)).')';
        $count = fn (?array $match): ?int => $match === null ? null : (self::NUMBERS[$match[1]] ?? (int) $match[1]);
        $found = [
            'beds' => $count($this->take("{$number} ?\\+?(?: or more)?(?: |-)?(?:bed ?rooms?|beds?|br|bdrm)\\+?")),
            'baths' => $count($this->take("{$number} ?\\+?(?: or more)?(?: |-)?(?:bath ?rooms?|baths?)\\+?")),
            'cars' => $count($this->take("{$number} ?\\+?(?: or more)?(?: |-)?(?:car(?: ?spaces?| ?parks?| garage)?|cars|garages?|parking(?: spaces?)?)")),
        ];
        $found['cars'] ??= $this->take('double (?:lock ?up )?garage') !== null ? 2 : ($this->take('(?:off ?street )?parking|car ?space|car ?port') !== null ? 1 : null);

        return $found;
    }

    /** @return array{land: int|null} */
    private function land(): array
    {
        $match = $this->take('(?:over |at least |more than |min(?:imum)? )?([\d,.]+) ?(acres?|hectares?|ha|m2|sqm|square met(?:re|er)s?)(?: or more| ?\+| block| of land| land)*');

        if ($match === null) {
            return ['land' => null];
        }

        $size = (float) str_replace(',', '', $match[1]);

        return ['land' => (int) round($size * (str_starts_with($match[2], 'acre') ? 4046.856 : (str_starts_with($match[2], 'h') ? 10_000 : 1)))];
    }

    /** @return array{min: int|null, max: int|null} */
    private function money(string $market): array
    {
        $sum = '\$? ?(\d[\d,]*(?:\.\d+)?) ?(k|m|mil|million|thousand)?';
        $week = '(?: ?(?:per week|a week|\/ ?w(?:ee)?k|pw))?';
        $read = function (string $number, string $unit) use ($market): int {
            $value = (float) str_replace(',', '', $number);
            $value *= match (true) {
                $unit === 'k' || $unit === 'thousand' => 1000, $unit !== '' => 1_000_000,
                // "under 900" for a sale means 900 thousand, and "1.2" means 1.2 million.
                $market !== 'rent' && $value < 20 => 1_000_000, $market !== 'rent' && $value < 10_000 => 1000, default => 1,
            };

            return (int) round($value);
        };

        if (($match = $this->take("(?:between |from )?{$sum} ?(?:-|to|and) ?{$sum}{$week}")) !== null) {
            // "700 to 900k" gives both sides the same unit.
            $first = $match[2] !== '' ? $match[2] : (((float) str_replace(',', '', $match[1])) < 10_000 ? ($match[4] ?? '') : '');

            return ['min' => $read($match[1], $first), 'max' => $read($match[3], $match[4] ?? '')];
        }

        if (($match = $this->take("(?:over|above|more than|from|at least|min(?:imum)?(?: of)?) {$sum}{$week}")) !== null) {
            return ['min' => $read($match[1], $match[2] ?? ''), 'max' => null];
        }

        if (($match = $this->take("(?:under|below|up to|less than|max(?:imum)?(?: of)?|no more than|budget(?: of| is)?|around|about) {$sum}{$week}")) !== null || ($match = $this->take("\\$ ?(\\d[\\d,]*(?:\\.\\d+)?) ?(k|m|mil|million|thousand)?{$week}")) !== null || ($match = $this->take('(\d[\d,]*(?:\.\d+)?) ?(k|mil|million|thousand)')) !== null) {
            return ['min' => null, 'max' => $read($match[1], $match[2] ?? '')];
        }

        return ['min' => null, 'max' => null];
    }

    /**
     * @param  array<string, string>  $all
     * @return list<string>
     */
    private function types(array $all): array
    {
        return array_values(array_filter(array_keys($all), fn (string $name): bool => $this->take("(?:{$all[$name]})") !== null));
    }

    /** @return list<string> */
    private function suburbs(): array
    {
        $found = [];
        $state = $this->take('(vic|victoria|nsw|new south wales|qld|queensland|wa|western australia|sa|south australia|tas|tasmania|act|canberra|nt|northern territory)');
        $short = $state === null ? null : (['victoria' => 'vic', 'new south wales' => 'nsw', 'queensland' => 'qld', 'western australia' => 'wa', 'south australia' => 'sa', 'tasmania' => 'tas', 'canberra' => 'act', 'northern territory' => 'nt'][$state[1]] ?? $state[1]);

        while (($postcode = $this->take('(\d{4})')) !== null) {
            $found[] = $postcode[1];
        }

        $words = preg_split('/[ ,]+/', trim($this->text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $names = [];

        for ($length = 4; $length > 0; $length--) {
            for ($start = 0; $start + $length <= count($words); $start++) {
                $name = array_slice($words, $start, $length);

                if (! in_array($name[0], self::SMALL, true) && ! in_array(end($name), self::SMALL, true) || $length > 1 && $name[0] === 'the') {
                    $names[] = implode(' ', $name);
                }
            }
        }

        $known = [];

        foreach ($this->places->called($names) as $suburb) {
            // Several states have a Richmond. The state decides, or else the biggest one, and people can change it.
            if ($short === null || Str::lower($suburb->state) === $short) {
                $known[Str::lower($suburb->name)] ??= $suburb->slug;
            }
        }

        foreach ($names as $name) {
            if (isset($known[$name]) && $this->take(preg_quote($name, '/')) !== null) {
                $found[] = $known[$name];
            }
        }

        return $found === [] && $short !== null ? [$short] : $found;
    }

    /** @return list<string> */
    private function mentions(): array
    {
        return array_slice(array_values(array_filter(self::MENTIONS, fn (string $word): bool => $this->take(preg_quote(rtrim($word, 's'), '/').'(?:s|es)?') !== null)), 0, 6);
    }

    /** @return list<string> */
    private function left(): array
    {
        $words = preg_split('/[ ,.+\/-]+/', $this->text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) > 2 && ! in_array($word, self::SMALL, true)))), 0, 8);
    }

    /**
     * @param  list<string>  $left
     * @return array<string, mixed>|null
     */
    private function ask(string $typed, array $left): ?array
    {
        $key = 'search.ai.'.hash('sha256', Str::lower(trim($typed)));
        $held = Cache::get($key);

        if (is_array($held)) {
            return $held;
        }

        $answer = $this->desk->free(Task::Search, self::AI_RULES, 'Not understood: '.implode(', ', $left)."\nWhole request: ".mb_substr($typed, 0, 300), 80);
        $found = $answer === null ? null : json_decode((string) preg_replace('/^```(?:json)?|```$/m', '', trim($answer)), true);

        if (! is_array($found)) {
            return null;
        }

        Cache::put($key, $found, now()->addWeek());

        return $found;
    }

    /**
     * Finds words, and takes them out so nothing is counted twice.
     *
     * @return list<string>|null
     */
    private function take(string $pattern): ?array
    {
        if (preg_match("/(?<=[ ,]){$pattern}(?=[ ,.]|$)/", $this->text, $match) !== 1) {
            return null;
        }

        $this->text = (string) preg_replace("/(?<=[ ,]){$pattern}(?=[ ,.]|$)/", ' ', $this->text, 1);

        return array_values($match);
    }
}
