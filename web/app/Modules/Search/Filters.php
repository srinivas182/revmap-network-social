<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Listings\Contracts\Kind;
use Illuminate\Support\Str;

/**
 * What someone looks for. It is read from a web address, a saved search or plain
 * words, and every way in passes the same checks.
 */
final readonly class Filters
{
    public const MARKETS = ['buy', 'rent', 'sold', 'let'];

    public const SORTS = ['new', 'featured', 'boosted', 'old', 'low', 'high', 'visit', 'match'];

    /** Listed in the last so many days. */
    public const DAYS = [7, 30, 60];

    public const PAGE = 24;

    /** These can also be an exact number. */
    public const COUNTED = ['beds', 'baths', 'cars'];

    /**
     * @param  list<string>  $places  suburb addresses such as lara-vic-3212, a postcode or a state
     * @param  list<string>  $kinds
     * @param  list<string>  $types  only these types
     * @param  list<string>  $not  never these types
     * @param  list<string>  $features  the home must have every one
     * @param  list<string>  $words  the listing must mention every one
     * @param  list<array{0: float, 1: float}>  $area  corners of a drawn area, longitude first
     * @param  string|null  $school  inside the zone of this school, or close to it
     * @param  int|null  $days  listed in the last so many days
     * @param  bool  $snb  only homes with a Socialiser Network Bonus
     * @param  list<string>  $exact  which of beds, baths and cars must be this number, no more
     * @param  string|null  $age  new or established
     * @param  string|null  $method  auction or private
     * @param  bool  $firm  leave out homes that are under offer
     * @param  list<float>  $box  the part of the map in sight: west, south, east, north
     * @param  bool  $unpriced  only homes that show no price
     * @param  bool  $some  one of the features is enough, and the homes with most of them come first
     * @param  bool  $early  homes in Early Access. Only the search page reads it, for a person who may open them
     */
    private function __construct(
        public string $market, public array $places, public array $kinds, public array $types, public array $not,
        public ?int $min, public ?int $max, public ?int $beds, public ?int $baths, public ?int $cars, public ?int $land,
        public array $features, public array $words, public array $area, public ?string $school, public bool $visits, public bool $unpriced, public string $sort, public int $page, public ?int $days, public bool $snb,
        public array $exact, public ?int $landmax, public ?int $floor, public ?int $floormax, public ?string $age, public ?string $method, public bool $firm, public array $box, public bool $some, public bool $early,
    ) {}

    /** @param array<string, mixed> $input anything that makes no sense is left out */
    public static function from(array $input): self
    {
        $number = fn (string $key, int $most): ?int => is_scalar($input[$key] ?? null) && ctype_digit((string) $input[$key]) && (int) $input[$key] > 0 ? min($most, (int) $input[$key]) : null;
        $one = fn (string $key, array $all, string $else): string => in_array($input[$key] ?? null, $all, true) ? (string) $input[$key] : $else;
        $types = array_values(array_unique(array_merge(...array_map(fn (Kind $kind): array => $kind->categories(), Kind::cases()))));
        $wanted = self::list($input['types'] ?? [], $types, 20);
        // Someone who typed them the wrong way round still means the same range.
        $range = function (string $low, string $high, int $most) use ($number): array {
            [$from, $to] = [$number($low, $most), $number($high, $most)];

            return $from !== null && $to !== null ? [min($from, $to), max($from, $to)] : [$from, $to];
        };
        [[$min, $max], [$land, $landMost], [$floor, $floorMost]] = [$range('min', 'max', 9_999_999_999), $range('land', 'landmax', 100_000_000_000), $range('floor', 'floormax', 100_000_000)];
        $either = fn (string $key, array $all): ?string => in_array($input[$key] ?? null, $all, true) ? (string) $input[$key] : null;

        return new self(
            $one('market', self::MARKETS, 'buy'),
            array_slice(array_values(array_filter(self::strings($input['places'] ?? []), fn (string $place): bool => preg_match('/^[a-z0-9-]{2,100}$/', $place) === 1)), 0, 20),
            self::list($input['kinds'] ?? [], array_column(Kind::cases(), 'value'), 6), $wanted, array_values(array_diff(self::list($input['not'] ?? [], $types, 20), $wanted)),
            $min, $max, $number('beds', 20), $number('baths', 20), $number('cars', 20), $land,
            array_slice(array_map(fn (string $feature): string => mb_substr($feature, 0, 60), self::strings($input['features'] ?? [])), 0, 15),
            array_slice(array_values(array_filter(array_map(fn (string $word): string => trim((string) preg_replace('/[^\p{L}\p{N} -]+/u', ' ', mb_substr($word, 0, 40))), self::strings($input['words'] ?? [])))), 0, 6),
            self::corners($input['area'] ?? null), is_string($input['school'] ?? null) && preg_match('/^[a-z0-9-]{1,210}-\d{1,9}$/', $input['school']) === 1 ? $input['school'] : null, filter_var($input['visits'] ?? false, FILTER_VALIDATE_BOOL), filter_var($input['unpriced'] ?? false, FILTER_VALIDATE_BOOL),
            $one('sort', self::SORTS, 'new'), min(100, $number('page', 100) ?? 1),
            in_array($number('days', 60), self::DAYS, true) ? $number('days', 60) : null, filter_var($input['snb'] ?? false, FILTER_VALIDATE_BOOL),
            array_values(array_filter(self::list($input['exact'] ?? [], self::COUNTED, 3), fn (string $key): bool => $number($key, 20) !== null)), $landMost, $floor, $floorMost, $either('age', ['new', 'established']), $either('method', ['auction', 'private']), filter_var($input['firm'] ?? false, FILTER_VALIDATE_BOOL), self::edges($input['box'] ?? null), filter_var($input['some'] ?? false, FILTER_VALIDATE_BOOL), filter_var($input['early'] ?? false, FILTER_VALIDATE_BOOL),
        );
    }

    /** @return array<string, mixed> only what was chosen, in one order, so two equal searches look equal */
    public function toArray(): array
    {
        return array_filter([
            'market' => $this->market, 'places' => $this->places, 'kinds' => $this->kinds, 'types' => $this->types, 'not' => $this->not, 'min' => $this->min, 'max' => $this->max,
            'beds' => $this->beds, 'baths' => $this->baths, 'cars' => $this->cars, 'land' => $this->land,
            'exact' => $this->exact, 'landmax' => $this->landmax, 'floor' => $this->floor, 'floormax' => $this->floormax, 'age' => $this->age, 'method' => $this->method, 'firm' => $this->firm, 'box' => implode(',', $this->box), 'features' => $this->features, 'words' => $this->words,
            'area' => implode('~', array_map(fn (array $one): string => "{$one[0]},{$one[1]}", $this->area)), 'school' => $this->school, 'visits' => $this->visits, 'days' => $this->days, 'snb' => $this->snb, 'unpriced' => $this->unpriced, 'some' => $this->some, 'early' => $this->early, 'sort' => $this->sort === 'new' ? null : $this->sort,
        ], fn (mixed $value): bool => ! in_array($value, [null, [], '', false], true));
    }

    /** @param array<string, mixed> $change */
    public function with(array $change): self
    {
        return self::from([...$this->toArray(), 'page' => $this->page, ...$change]);
    }

    public function hasPrice(): bool
    {
        return $this->min !== null || $this->max !== null;
    }

    /**
     * @param  list<string>  $places  suburb names by address
     * @param  string|null  $school  its name, when we have it
     */
    public function name(array $places, ?string $school = null): string
    {
        $what = $this->types !== [] ? implode(', ', array_slice($this->types, 0, 2)) : ($this->kinds === [] ? 'Homes' : implode(', ', array_map(fn (string $kind): string => Kind::from($kind)->label(), $this->kinds)));
        $money = fn (int $sum): string => $sum >= 1_000_000 ? '$'.rtrim(rtrim(number_format($sum / 1_000_000, 2), '0'), '.').'m' : ($sum >= 10_000 ? '$'.round($sum / 1000).'k' : '$'.number_format($sum));

        return implode(', ', array_filter([
            $what.($places === [] ? '' : ' in '.implode(', ', array_slice($places, 0, 2)).(count($places) > 2 ? ' and '.(count($places) - 2).' more' : '')),
            ['buy' => null, 'rent' => 'to rent', 'sold' => 'sold', 'let' => 'let'][$this->market], $this->beds === null ? null : $this->beds.(in_array('beds', $this->exact, true) ? '' : '+').' beds',
            $this->min !== null && $this->max !== null ? "{$money($this->min)} to {$money($this->max)}" : ($this->max !== null ? "up to {$money($this->max)}" : ($this->min !== null ? "from {$money($this->min)}" : null)),
            $this->early ? 'in Early Access' : null, $this->area === [] && $this->box === [] ? null : 'in my area', $this->school === null ? null : 'near '.($school ?? Str::headline((string) preg_replace('/-(vic|nsw|qld|wa|sa|tas|act|nt)-\d+$/', '', $this->school))),
        ]));
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        $value = is_string($value) ? explode(',', $value) : (is_array($value) ? $value : []);

        return array_values(array_unique(array_filter(array_map(fn (mixed $one): string => is_scalar($one) ? trim((string) $one) : '', $value), fn (string $one): bool => $one !== '')));
    }

    /**
     * @param  list<string>  $known
     * @return list<string>
     */
    private static function list(mixed $value, array $known, int $most): array
    {
        return array_slice(array_values(array_intersect($known, self::strings($value))), 0, $most);
    }

    /** @return list<float> */
    private static function edges(mixed $value): array
    {
        if (! is_string($value) || preg_match('/^-?\d{1,3}(\.\d{1,7})?(,-?\d{1,3}(\.\d{1,7})?){3}$/', $value) !== 1) {
            return [];
        }

        $box = array_map(floatval(...), explode(',', $value));

        return $box[0] < $box[2] && $box[1] < $box[3] && $box[0] >= -180 && $box[2] <= 180 && $box[1] >= -90 && $box[3] <= 90 ? $box : [];
    }

    /** @return list<array{0: float, 1: float}> */
    private static function corners(mixed $value): array
    {
        if (! is_string($value) || preg_match('/^(-?\d{1,3}(\.\d{1,7})?,-?\d{1,2}(\.\d{1,7})?)(~-?\d{1,3}(\.\d{1,7})?,-?\d{1,2}(\.\d{1,7})?){2,99}$/', $value) !== 1) {
            return [];
        }

        return array_map(function (string $corner): array {
            [$lng, $lat] = explode(',', $corner);

            return [(float) $lng, (float) $lat];
        }, explode('~', $value));
    }
}
