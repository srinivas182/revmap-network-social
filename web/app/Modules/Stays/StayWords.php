<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Turns "beach house for 8 with a dog, last weekend of January" into a search. Rules do the work, so the same words always
 * give the same answer. AI may only add features to what is left, and what nobody understood is shown, never hidden.
 */
final class StayWords
{
    private const NUMBERS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'twelve' => 12];

    private const MONTHS = ['jan(?:uary)?', 'feb(?:ruary)?', 'mar(?:ch)?', 'apr(?:il)?', 'may', 'june?', 'july?', 'aug(?:ust)?', 'sep(?:t(?:ember)?)?', 'oct(?:ober)?', 'nov(?:ember)?', 'dec(?:ember)?'];

    private const KINDS = ['House' => 'houses?', 'Apartment' => '(?:apartments?|units?|flats?)', 'Cottage' => 'cottages?', 'Cabin' => '(?:cabins?|huts?|chalets?)', 'Villa' => 'villas?', 'Loft' => 'lofts?', 'Bungalow' => 'bungalows?', 'Farm' => '(?:farms?|farm ?stays?)', 'Guesthouse' => 'guest ?houses?', 'Barn' => 'barns?', 'Tiny home' => 'tiny (?:homes?|houses?)'];

    private const FEATURES = [
        'Pets allowed' => '(?:(?:with )?(?:a |my |our |the )?(?:dogs?|pets?|cats?|puppy)(?: friendly| allowed| ok)?|pet ?friendly)', 'Beach access' => '(?:beach(?:front)?|near the (?:beach|sea|ocean|surf)|surf)', 'Hot tub' => '(?:hot ?tubs?|spas?|jacuzzi)', 'Pool' => '(?:swimming )?pools?', 'Open fireplace' => '(?:(?:open )?fire ?places?|log fire|wood ?fire)', 'Fire pit' => 'fire ?pits?',
        'Ocean view' => '(?:ocean|sea) views?', 'Mountain view' => 'mountain views?', 'Lake access' => 'lakes?', 'Waterfront' => '(?:waterfront|on the water|river)', 'Air conditioning' => '(?:air ?con(?:ditioning|ditioned)?|ac)', 'Wifi' => '(?:wi ?fi|internet)', 'EV charger' => '(?:ev|electric car)(?: charg(?:er|ing))?', 'BBQ grill' => '(?:bbq|barbecue)', 'Crib' => '(?:cribs?|cots?|baby)', 'Sauna' => 'saunas?', 'Breakfast' => 'breakfast',
        'Step-free entrance' => '(?:wheel ?chair(?: friendly| accessible)?|step ?free|no steps)', 'Washer' => '(?:washing machine|washer)', 'Kayaks' => 'kayaks?', 'Bikes' => '(?:bikes?|bicycles?)', 'Free parking' => 'parking', 'Ski-in and ski-out' => '(?:ski(?:ing)?|snow)', 'Walk to shops' => 'shops?', 'Gym' => 'gym', 'Kitchen' => 'kitchen',
    ];

    private const SMALL = ['a', 'an', 'the', 'and', 'or', 'with', 'in', 'near', 'close', 'to', 'by', 'at', 'on', 'of', 'for', 'from', 'my', 'me', 'i', 'we', 'want', 'need', 'looking', 'find', 'show', 'please', 'home', 'homes', 'place', 'places', 'stay', 'stays', 'holiday', 'something', 'that', 'has', 'is', 'are', 'some', 'around', 'us', 'our', 'family', 'would', 'like', 'nice', 'good', 'where', 'can', 'bring', 'come', 'within', 'is', 'night', 'nights', 'weekend', 'days', 'trip', 'people', 'kids', 'adults', 'this', 'next', 'big', 'small', 'quiet'];

    private const AI_RULES = 'You help a search for holiday homes in Australia. The facts are words that a rule-based reader did not understand, and the whole request. Answer with one JSON object and nothing else. Only one key is allowed: "features", a list of at most 4, taken only from this list: ';

    private string $text = '';

    public function __construct(private readonly PlaceFinder $places, private readonly AiDesk $desk) {}

    /** @return array{query: array<string, mixed>, left: list<string>} */
    public function read(string $typed, bool $mayUseAi = false): array
    {
        $this->text = ' '.trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9$.,\/ -]+/', ' ', str_replace("'", '', Str::lower(Str::ascii(mb_substr($typed, 0, 300))))))).' ';
        $number = '(\d{1,2}|'.implode('|', array_keys(self::NUMBERS)).')';
        $count = fn (?array $found): ?int => $found === null ? null : (self::NUMBERS[$found[1]] ?? (int) $found[1]);
        $price = $this->take('(?:under|below|up to|less than|max(?:imum)?) ?\$? ?(\d{2,5})(?: dollars)?(?: (?:a|per) night)?') ?? $this->take('\$ ?(\d{2,5})(?: (?:a|per) night)?');
        $query = ['rooms' => $count($this->take("{$number}(?: or more)?[ -]?(?:bed ?rooms?|beds?|br)")), 'most' => $price === null ? null : (int) $price[1]];
        $nights = $count($this->take("(?:for )?{$number} nights?"));
        [$arrive, $leave] = $this->days($nights);
        $query['guests'] = $count($this->take("(?:for|sleeps?) {$number}(?: (?:people|guests?|persons?|adults?|of us))?") ?? $this->take("{$number} (?:people|guests?|persons?|adults?|of us)")) ?? ($this->take('(?:for (?:two|a couple)|couples?|romantic|honeymoon)') === null ? null : 2);
        // The features before the kind: a "beach house" wants the beach and a house.
        $query['has'] = $this->all(self::FEATURES);
        $query['kind'] = $this->all(self::KINDS)[0] ?? null;
        $query['place'] = $this->town()?->slug;
        $left = array_values(array_unique(array_filter(preg_split('/[ ,.\/-]+/', $this->text) ?: [], fn (string $word): bool => mb_strlen($word) > 1 && ! in_array($word, self::SMALL, true) && ! is_numeric($word))));

        if ($left !== [] && $mayUseAi) {
            $query['has'] = array_values(array_unique([...$query['has'], ...$this->ask($typed, $left)]));
        }

        return ['query' => array_filter([...$query, 'arrive' => $arrive?->toDateString(), 'leave' => $leave?->toDateString()], fn (mixed $one): bool => $one !== null && $one !== []), 'left' => $left];
    }

    /** @return array{CarbonImmutable|null, CarbonImmutable|null} */
    private function days(?int $nights): array
    {
        $today = Nights::today();
        $month = '('.implode('|', self::MONTHS).')';
        $long = max(1, $nights ?? 2);

        // "last weekend of January", "second weekend in march"
        if (($found = $this->take("(first|second|third|fourth|last) weekend (?:of|in) {$month}")) !== null) {
            $first = $this->month($found[2], $today);
            $friday = $found[1] === 'last' ? $this->lastFriday($first) : $this->firstFriday($first)->addWeeks((int) array_search($found[1], ['first', 'second', 'third', 'fourth'], true));

            return [$friday, $friday->addDays($long)];
        }

        $week = '(?:(mon|tues?|wed(?:nes)?|thu(?:rs)?|fri|sat(?:ur)?|sun)(?:day)?)';
        $which = fn (string $word): int => (int) array_search(substr($word, 0, 3), ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'], true);

        // "last monday of january", "first friday in march"
        if (($found = $this->take("(?:the )?(first|second|third|fourth|last) {$week} (?:of|in) {$month}")) !== null) {
            $first = $this->month($found[3], $today);
            $find = function (CarbonImmutable $first) use ($found, $which): CarbonImmutable {
                $day = $which($found[2]);
                $at = $first->addDays(($day - $first->dayOfWeek + 7) % 7);

                return $found[1] === 'last' ? ($at->addWeeks(4)->isSameMonth($first) ? $at->addWeeks(4) : $at->addWeeks(3)) : $at->addWeeks((int) array_search($found[1], ['first', 'second', 'third', 'fourth'], true));
            };
            $arrive = $find($first);
            // This month, but that day is over: the same one next year.
            $arrive = $arrive->lessThan($today) ? $find($first->addYear()) : $arrive;

            return [$arrive, $arrive->addDays($long)];
        }

        // "next friday", "on monday"
        if (($found = $this->take("(this |next |on |from )?(?:the )?{$week}")) !== null && $found !== []) {
            $day = $which($found[2]);
            $arrive = $today->addDays(($day - $today->dayOfWeek + 7) % 7);
            $arrive = $found[1] === 'next ' && $today->diffInDays($arrive) < 2 ? $arrive->addWeek() : $arrive;

            return [$arrive, $arrive->addDays($long)];
        }

        if (($found = $this->take('(this|next|the) weekend')) !== null) {
            $friday = $today->isFriday() ? $today : ($today->isSaturday() ? $today : $today->next(CarbonImmutable::FRIDAY));
            $friday = $found[1] === 'next' && $today->diffInDays($friday) < 7 && ! $today->isSunday() ? $friday->next(CarbonImmutable::FRIDAY) : $friday;

            return [$friday, $friday->addDays($friday->isSaturday() && $nights === null ? 1 : $long)];
        }

        // "15 to 18 january", "15 jan to 2 feb", "15-18 jan"
        if (($found = $this->take("(?:from )?(\\d{1,2})(?:st|nd|rd|th)?(?: {$month})? ?(?:to|until|till|-) ?(\\d{1,2})(?:st|nd|rd|th)? {$month}")) !== null) {
            $start = $this->month($found[2] !== '' ? $found[2] : $found[4], $today);
            $end = $this->month($found[4], $start);
            $arrive = $start->setDay(min((int) $found[1], $start->daysInMonth));
            $leave = $end->setDay(min((int) $found[3], $end->daysInMonth));

            return $arrive->greaterThanOrEqualTo($today) && $leave->greaterThan($arrive) ? [$arrive, $leave] : [null, null];
        }

        if (($found = $this->take("(?:from |on )?(?:the )?(\\d{1,2})(?:st|nd|rd|th)?(?: of)? {$month}")) !== null) {
            $start = $this->month($found[2], $today);
            $arrive = $start->setDay(min((int) $found[1], $start->daysInMonth));

            return $arrive->greaterThanOrEqualTo($today) ? [$arrive, $arrive->addDays($long)] : [null, null];
        }

        return [null, null];
    }

    /** The first day of this month, this year or the next one. */
    private function month(string $word, CarbonImmutable $from): CarbonImmutable
    {
        foreach (self::MONTHS as $at => $pattern) {
            if (preg_match("/^{$pattern}$/", $word) === 1) {
                $first = CarbonImmutable::create($from->year, $at + 1, 1, 0, 0, 0, 'UTC') ?? $from;

                return $first->endOfMonth()->lessThan($from) ? $first->addYear() : $first;
            }
        }

        return $from->startOfMonth();
    }

    private function firstFriday(CarbonImmutable $first): CarbonImmutable
    {
        return $first->isFriday() ? $first : $first->next(CarbonImmutable::FRIDAY);
    }

    /** The last Friday whose Saturday is in the month too. */
    private function lastFriday(CarbonImmutable $first): CarbonImmutable
    {
        $saturday = $first->endOfMonth()->startOfDay();
        $saturday = $saturday->isSaturday() ? $saturday : $saturday->previous(CarbonImmutable::SATURDAY);

        return $saturday->subDay();
    }

    private function town(): ?Suburb
    {
        $words = array_values(array_filter(explode(' ', str_replace(',', ' ', $this->text))));
        $names = [];

        foreach ([4, 3, 2, 1] as $long) {
            for ($at = 0; $at + $long <= count($words); $at++) {
                $some = array_slice($words, $at, $long);
                $long === 1 && (in_array($some[0], self::SMALL, true) || mb_strlen($some[0]) < 4) || $names[] = implode(' ', $some);
            }
        }

        foreach ($names as $name) {
            $found = $this->places->called([$name])[0] ?? null;

            if ($found !== null) {
                $this->text = (string) preg_replace('/(?<= )'.preg_quote($name, '/').'(?=[ ,])/', ' ', $this->text, 1);

                return $found;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $words
     * @return list<string>
     */
    private function all(array $words): array
    {
        return array_values(array_filter(array_keys($words), fn (string $one): bool => $this->take($words[$one]) !== null));
    }

    /** @return array<int, string>|null what was found, which is then gone from the text */
    private function take(string $pattern): ?array
    {
        if (preg_match("/(?<=[ ,.]){$pattern}(?=[ ,.])/", $this->text, $found) !== 1) {
            return null;
        }

        $this->text = (string) preg_replace("/(?<=[ ,.]){$pattern}(?=[ ,.])/", ' ', $this->text, 1);

        return $found;
    }

    /**
     * @param  list<string>  $left
     * @return list<string>
     */
    private function ask(string $typed, array $left): array
    {
        $answer = $this->desk->free(Task::Search, self::AI_RULES.implode(', ', array_keys(self::FEATURES)).'. Leave out anything you are not sure of. An empty list is a good answer.', 'Not understood: '.implode(', ', $left)."\nThe whole request: ".mb_substr($typed, 0, 300), 60);
        $found = $answer === null ? null : json_decode((string) preg_replace('/^[^{]*|[^}]*$/', '', $answer), true);

        return is_array($found) && is_array($found['features'] ?? null) ? array_slice(array_values(array_intersect(array_keys(self::FEATURES), array_filter($found['features'], is_string(...)))), 0, 4) : [];
    }
}
