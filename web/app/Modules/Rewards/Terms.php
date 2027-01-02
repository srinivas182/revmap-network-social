<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Platform\Support\Cents;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What a rule says. Checked once when it is saved, and then only read. */
final readonly class Terms
{
    public const RELEASES = ['paid' => 'When it is paid', 'sold' => 'When the home is sold or let', 'ended' => 'When the home is sold, let or taken off', 'closed' => 'When the package is over: sold, let, given up, or after 12 months'];

    public const POINTS = ['opened' => 1, 'asked' => 5, 'booked' => 10, 'came' => 20, 'offered' => 40, 'contract' => 45, 'bought' => 100];

    /** The checked activities of the reward model of Wes, version 6: only real steps earn, and looking does not. */
    public const TOP_POINTS = ['opened' => 0, 'asked' => 12, 'booked' => 20, 'came' => 32, 'offered' => 40, 'contract' => 45, 'bought' => 150];

    /** More than this never fit when the least is 2% of all points. So 50 means: everyone who did real marketing. */
    public const EVERYONE = 50;

    public const CREDITS = ['buyer', 'work', 'top'];

    public const STATES = ['VIC', 'NSW', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'];

    /**
     * @param  array<string, int>  $shares  who => hundredths of a percent, together 10,000
     * @param  int|null  $months  introducers earn this long after the first payment; null for always
     * @param  string  $release  what must happen first: paid, sold or ended
     * @param  int  $days  how long it waits after that
     * @param  string  $credit  buyer: who brought the buyer; work: everyone who brought people, by points; top: only the best few, by every step of their people
     * @param  array<string, int>  $points
     * @param  string  $both  when two people shared with the same person: first, last or even
     * @param  bool  $agency  people of the agency that sells the home may earn as sharers
     * @param  string  $check  a person at SRE says yes: all, over or none
     * @param  int  $over  in cents, for check = over
     * @param  int  $wait  days after payment; a home that is not sold by then earns nobody anything
     * @param  list<string>  $states  only homes in these states; empty for all
     * @param  int  $top  how many people share, for credit = top
     * @param  int  $least  hundredths of a percent of all points; who has less gets nothing, for credit = top
     * @param  int  $fades  days until a step counts nothing any more, 0 for never, for credit = top
     * @param  int|null  $raise  hundredths of a percent for sharers when an agent pays extra to raise the bonus; null is the same as always
     * @param  string  $empty  when nobody earned it: sre keeps it, or hold it until a person decides
     */
    public function __construct(public array $shares, public ?int $months, public string $release, public int $days, public string $credit, public array $points, public string $both, public bool $agency, public string $check, public int $over, public int $wait, public array $states = [], public int $top = 5, public int $least = 200, public int $fades = 180, public string $empty = 'sre', public ?int $raise = null) {}

    /** @param array<string, mixed> $saved */
    public static function from(array $saved): self
    {
        // The database gives the keys back in its own order. People read them from the nearest to the farthest.
        $points = array_replace(self::POINTS, array_map(intval(...), array_intersect_key((array) ($saved['points'] ?? []), self::POINTS)));
        $shares = array_map(intval(...), $saved['shares'] ?? ['sre' => 10000]);
        $shares = array_replace(array_intersect_key(array_fill_keys(array_column(Who::cases(), 'value'), 0), $shares), $shares);

        return new self($shares, isset($saved['months']) ? (int) $saved['months'] : null, (string) ($saved['release'] ?? 'paid'), (int) ($saved['days'] ?? 14), (string) ($saved['credit'] ?? 'buyer'), $points, (string) ($saved['both'] ?? 'first'), (bool) ($saved['agency'] ?? false), (string) ($saved['check'] ?? 'all'), (int) ($saved['over'] ?? 0), (int) ($saved['wait'] ?? 365), array_values($saved['states'] ?? []), (int) ($saved['top'] ?? 5), (int) ($saved['least'] ?? 200), (int) ($saved['fades'] ?? 180), (string) ($saved['empty'] ?? 'sre'), isset($saved['raise']) ? (int) $saved['raise'] : null);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, kind: string, part: string, terms: self}
     */
    public static function read(array $input): array
    {
        $good = Validator::make($input, [
            'name' => ['required', 'string', 'max:60'], 'kind' => ['required', Rule::in(['listing', 'advert', 'credits', 'offers', 'early', RewardRule::ANY])], 'part' => ['required', Rule::in(['whole', 'fee', 'social'])],
            'shares' => ['required', 'array:'.implode(',', array_column(Who::cases(), 'value'))], 'shares.*' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'months' => ['nullable', 'integer', 'min:1', 'max:120'], 'release' => ['required', Rule::in(array_keys(self::RELEASES))], 'days' => ['required', 'integer', 'min:0', 'max:180'],
            'credit' => ['required', Rule::in(self::CREDITS)], 'points' => ['array:'.implode(',', array_keys(self::POINTS))], 'points.*' => ['nullable', 'integer', 'min:0', 'max:1000'], 'both' => ['required', Rule::in(['first', 'last', 'even'])], 'agency' => ['required', 'boolean'],
            'check' => ['required', Rule::in(['all', 'over', 'none'])], 'over' => ['nullable', 'integer', 'min:0', 'max:100000'], 'wait' => ['required', 'integer', 'min:30', 'max:1095'], 'top' => ['nullable', 'integer', 'min:1', 'max:50'], 'least' => ['nullable', 'integer', 'min:0', 'max:5000'], 'fades' => ['nullable', 'integer', 'min:0', 'max:1095'], 'empty' => ['nullable', Rule::in(['sre', 'hold'])], 'raise' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'], 'states' => ['array'], 'states.*' => [Rule::in(self::STATES)],
        ], ['name.required' => 'Give the rule a name.', 'shares.*.decimal' => 'Use at most 2 numbers after the point.'])->validate();
        $shares = array_map(fn (mixed $share): int => (int) round((float) $share * 100), $good['shares']);
        $shares = array_filter(array_map(fn (string $who): int => $shares[$who] ?? 0, array_combine($all = array_column(Who::cases(), 'value'), $all)));
        $sum = array_sum($shares);
        $problems = [];

        if ($sum !== 10000) {
            $problems['shares'] = 'The parts add up to '.self::percent($sum).'. They must be 100%.';
        } elseif (array_keys($shares) === ['sre']) {
            $problems['shares'] = 'Nobody but SRE earns with this. Give someone a part.';
        } elseif (isset($shares['sharer']) && $good['kind'] !== 'listing') {
            $problems['shares'] = 'Only a listing package can pay people who shared a home.';
        } elseif (isset($shares['sharer']) && $good['release'] === 'paid') {
            $problems['release'] = 'Who shared well is known when the home is sold. Choose one of the other two.';
        } elseif (self::hasGap($shares)) {
            $problems['shares'] = 'Give the nearest introducer a part first.';
        }

        if ($good['kind'] !== 'listing' && $good['release'] !== 'paid') {
            $problems['release'] = 'Only a home can be sold. Choose: when it is paid.';
        }

        if ($good['kind'] !== 'listing' && $good['part'] !== 'whole') {
            $problems['part'] = 'Only a listing package has two parts.';
        }

        if ($good['credit'] !== 'buyer' && array_sum(array_intersect_key($good['points'] ?? self::POINTS, self::POINTS)) === 0) {
            $problems['points'] = 'Give at least one step some points.';
        }

        $problems === [] || throw ValidationException::withMessages($problems);

        return ['name' => trim($good['name']), 'kind' => $good['kind'], 'part' => $good['part'], 'terms' => self::from([...$good, 'shares' => $shares, 'over' => (int) ($good['over'] ?? 0) * 100, 'raise' => isset($good['raise'], $shares['sharer']) ? (int) round((float) $good['raise'] * 100) : null, 'states' => $good['kind'] === 'listing' ? array_values($good['states'] ?? []) : []])];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** The law on paying people for introductions is not the same in each state. */
    public function fits(?string $address): bool
    {
        return $this->states === [] || (preg_match('/\b([A-Z]{2,3}) \d{4}$/', (string) $address, $found) === 1 && in_array($found[1], $this->states, true));
    }

    /**
     * The percentages that stand in the package itself. Everything else, such as when it is ready, stays as in the rule.
     *
     * @param  array{admin: int, levels: list<int>, social: int, raise: int, payout?: int}|null  $split
     */
    public function forPackage(string $part, ?array $split): self
    {
        // An offer plan has one part, and says itself how much of the price is for the network.
        $payout = $split['payout'] ?? null;

        if ($split === null || ($part === 'whole' && $payout === null)) {
            return $this;
        }

        if ($part === 'social') {
            return self::from([...$this->toArray(), 'shares' => ['sre' => $split['social'], 'sharer' => 10_000 - $split['social']], 'raise' => $split['raise']]);
        }

        $shares = [];

        foreach (['introducer', 'second', 'third', 'fourth', 'fifth', 'sixth'] as $at => $who) {
            // The level is a part of what the admin fee leaves.
            $shares[$who] = intdiv(intdiv(($payout ?? 10_000) * (10_000 - $split['admin']), 10_000) * ($split['levels'][$at] ?? 0), 10_000);
        }

        return self::from([...$this->toArray(), 'shares' => ['sre' => 10_000 - array_sum($shares), ...array_filter($shares)]]);
    }

    /** The same rule for extra money of an agent who raises the bonus. */
    public function raised(): self
    {
        return $this->raise === null || ! $this->has(Who::Sharer) ? $this : self::from([...$this->toArray(), 'shares' => ['sre' => 10_000 - $this->raise, 'sharer' => $this->raise]]);
    }

    /**
     * People earn their percent of the price with GST. The GST itself is owed to the tax office, so it comes out of the part of SRE.
     *
     * @return array<string, int> who => cents, together the money without GST
     */
    public function parts(int $net, int $gross): array
    {
        $all = Cents::divide($gross, $this->shares);
        $sre = Who::Sre->value;
        $people = array_sum($all) - ($all[$sre] ?? 0);

        // SRE keeps too little to pay the GST, so everyone gets their percent of what is left.
        return ! isset($all[$sre]) || $people > $net ? Cents::divide($net, $this->shares) : [...$all, $sre => $net - $people];
    }

    /** The same levels, in the same proportion, when this much of the money is paid out. */
    public function paying(int $payout): self
    {
        $people = array_diff_key($this->shares, [Who::Sre->value => 1]);
        $sum = array_sum($people);

        if ($sum === 0) {
            return $this;
        }

        $shares = array_filter(array_map(fn (int $one): int => intdiv($one * $payout, $sum), $people));

        return self::from([...$this->toArray(), 'shares' => ['sre' => 10_000 - array_sum($shares), ...$shares]]);
    }

    /** The same rule when nobody earns for sharing. That part stays with SRE. */
    public function withoutSharers(): self
    {
        return self::from([...$this->toArray(), 'shares' => ['sre' => ($this->shares['sre'] ?? 0) + ($this->shares['sharer'] ?? 0), ...array_diff_key($this->shares, ['sre' => 1, 'sharer' => 1])]]);
    }

    public function has(Who $who): bool
    {
        return ($this->shares[$who->value] ?? 0) > 0;
    }

    public function needsCheck(int $cents): bool
    {
        return $this->check === 'all' || ($this->check === 'over' && $cents > $this->over);
    }

    public static function percent(int $share): string
    {
        return rtrim(rtrim(number_format($share / 100, 2), '0'), '.').'%';
    }

    /** @return list<string> the rule in plain words, made from the rule itself so the two never differ */
    public function words(string $kind, string $part): array
    {
        $of = match ($part) {
            'fee' => 'the listing fee', 'social' => 'the social fee', default => match ($kind) {
                'advert' => 'the price of a local advert', 'credits' => 'the price of AI credits', 'offers' => 'the price of an offer plan', 'early' => 'the price of Early Access', RewardRule::ANY => 'everything else that a customer buys', default => 'the package price'
            }
        };
        $lines = [];

        foreach ($this->shares as $who => $share) {
            $percent = self::percent($share);
            $lines[] = match (Who::from($who)) {
                Who::Sre => null,
                Who::Introducer => "{$percent} of {$of} goes to the person who introduced the customer".($this->months === null ? '.' : ", for {$this->months} months after the first payment."),
                Who::Second => "{$percent} goes to the person who introduced that person.", Who::Third => "{$percent} goes two steps higher.", Who::Fourth => "{$percent} goes three steps higher.", Who::Fifth => "{$percent} goes four steps higher.", Who::Sixth => "{$percent} goes five steps higher.",
                Who::Sharer => "{$percent} of {$of} is for people who shared the home. ".$this->pays(),
            };
        }

        $this->has(Who::Sharer) && $lines[] = match ($this->both) {
            'first' => 'If two people shared with the same person, the first one gets it.', 'last' => 'If two people shared with the same person, the last one gets it.', default => 'If two people shared with the same person, they get the same.'
        };
        $lines[] = match ($this->release) {
            'sold' => 'It is earned when the home is sold or let', 'ended' => 'It is earned when the home is sold, let or taken off', 'closed' => 'It is earned when the package is over, sold or not', default => 'It is earned when the customer has paid'
        }.($this->days === 0 ? '.' : ", and is ready {$this->days} ".Str::plural('day', $this->days).' later.');
        $this->has(Who::Sharer) && $this->credit === 'top' && $lines[] = ($this->least === 0 ? '' : 'Whoever has less than '.self::percent($this->least).' of all points gets nothing. ').($this->fades === 0 ? '' : "A step counts less each day, and nothing after {$this->fades} days. ").($this->empty === 'hold' ? 'When nobody earned it, the seller chooses a community group.' : 'When nobody earned it, SRE keeps it.');
        $this->has(Who::Sharer) && $this->raise !== null && $lines[] = 'When an agent pays extra to raise the bonus, '.self::percent($this->raise).' of the extra is for people who shared.';
        $this->release === 'closed' && $this->has(Who::Introducer) && $lines[] = 'For a package by the day, the part for the listing is ready before that, because it never goes back.';
        $this->states === [] || $lines[] = 'Only for homes in '.Arr::join($this->states, ', ', ' and ').'.';
        $lines[] = 'A refund takes back the same part of the reward.';

        return array_values(array_filter($lines));
    }

    private function pays(): string
    {
        $points = implode(', ', array_filter(array_map(fn (string $step, int $points): string => $points === 0 ? '' : "{$step} {$points}", array_keys($this->points), $this->points)));

        return match ($this->credit) {
            'buyer' => 'It goes to who brought the buyer.', 'top' => 'It goes to '.($this->top >= self::EVERYONE ? 'everyone who did real marketing' : "the best {$this->top}").", by points for every step of the people they brought: {$points}.", default => "It is divided by points, for each person they brought: {$points}.",
        };
    }

    /** @param array<string, int> $shares */
    private static function hasGap(array $shares): bool
    {
        $levels = array_filter(Who::cases(), fn (Who $one): bool => $one->level() > 0 && isset($shares[$one->value]));

        return $levels !== [] && max(array_map(fn (Who $one): int => $one->level(), $levels)) !== count($levels);
    }
}
