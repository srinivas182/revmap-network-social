<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * A range from homes that really sold. Every sale it used is shown, so anyone can check it. It never takes one number for the truth.
 *
 * @phpstan-type Facts array{kind: string, suburb: string, beds: int|null, baths: int|null, cars: int|null, land: int|null}
 * @phpstan-type Used array{id: int, address: string, price: int, soldOn: string, kind: string, beds: int|null, baths: int|null, cars: int|null, land: int|null, why: list<string>, from: string, listing: int|null}
 * @phpstan-type Answer array{low: int, middle: int, high: int, trust: string, why: string, months: int, isWide: bool, sales: list<Used>}
 */
final class Range
{
    /** So many sales are enough. More of them would be less like the home. */
    private const MOST = 12;

    /** @var array<string, list<string>> */
    private array $near = [];

    public function __construct(private readonly PlaceFinder $places, private readonly Settings $settings) {}

    /**
     * @param  Facts  $facts
     * @param  list<int>  $leftOut  sales the owner says are not like their home
     * @return Answer|string the answer, or in words why there is none
     */
    public function of(array $facts, array $leftOut = [], ?CarbonImmutable $on = null, ?int $not = null): array|string
    {
        $on ??= CarbonImmutable::today();
        $least = (int) $this->settings->get('market.least-sales');
        $months = (int) $this->settings->get('market.months');
        $found = [];
        $span = $months;
        $isWide = false;

        // First this suburb and lately. Then longer ago, then the suburbs beside it.
        foreach ([[$months, false], [$months * 2, false], [$months, true], [$months * 2, true]] as [$span, $isWide]) {
            $found = $this->like($facts, $span, $isWide, $leftOut, $on, $not);

            if (count($found) >= max($least, 8)) {
                break;
            }
        }

        if (count($found) < $least) {
            return 'Only '.count($found).' homes like this sold here lately. We need '.$least.', so we give no range.';
        }

        $middle = $this->at($found, 0.5);
        // A price that is far away from all others is a mistake or another kind of sale.
        $found = array_values(array_filter($found, fn (array $one): bool => $one['sale']->price > $middle * 0.4 && $one['sale']->price < $middle * 2.5));

        if (count($found) < $least) {
            return 'The prices here are too different to say.';
        }

        [$low, $middle, $high] = [$this->at($found, 0.2), $this->at($found, 0.5), $this->at($found, 0.8)];
        [$low, $high] = [min($low, $middle * 0.95), max($high, $middle * 1.05)];

        if (($high - $low) * 100 / $middle > (int) $this->settings->get('market.widest')) {
            return 'Homes like this sold for very different prices, so a range would not help you.';
        }

        $spread = ($high - $low) / $middle;
        $trust = match (true) {
            count($found) >= 8 && ! $isWide && $spread <= 0.25 && $facts['beds'] !== null => 'high', $spread <= 0.4 && ! $isWide => 'fair', default => 'low'
        };

        return [
            'low' => $this->round($low, 'floor'), 'middle' => $this->round($middle, 'round'), 'high' => $this->round($high, 'ceil'), 'trust' => $trust, 'months' => $span, 'isWide' => $isWide,
            'why' => match ($trust) {
                'high' => 'Many homes like this sold here lately, for prices that are close together.', 'fair' => 'Some homes like this sold here. Their prices differ a little.', default => $isWide ? 'Few homes like this sold in this suburb, so we also looked at suburbs beside it.' : 'The prices of homes like this differ a lot.'
            },
            'sales' => array_map(fn (array $one): array => $this->show($one['sale'], $facts, $on), $found),
        ];
    }

    /**
     * @param  Facts  $facts
     * @param  list<int>  $leftOut
     * @return list<array{sale: Sale, weight: float}> the most alike first
     */
    private function like(array $facts, int $months, bool $isWide, array $leftOut, CarbonImmutable $on, ?int $not): array
    {
        $suburbs = [$facts['suburb'], ...($isWide ? $this->beside($facts['suburb']) : [])];
        $sales = Sale::query()->with('file')->whereIn('suburb', $suburbs)->where('kind', $facts['kind'])->whereNull('hidden_at')->where('sold_on', '>', $on->subMonths($months))->where('sold_on', '<=', $not === null ? $on : $on->subDay())
            ->when($leftOut !== [], fn ($query) => $query->whereKeyNot($leftOut))->when($not !== null, fn ($query) => $query->whereKeyNot($not))->orderByDesc('sold_on')->orderBy('id')->limit(400)->get();
        $seen = [];
        $found = [];

        // The sale of the agent knows the rooms, so it goes before the same sale from the government.
        foreach ($sales->sortBy(fn (Sale $one): int => $one->listing_id === null ? 1 : 0) as $one) {
            if ($one->same !== null && isset($seen[$one->same])) {
                continue;
            }

            $seen[(string) $one->same] = true;
            $weight = $this->weight($one, $facts, $on);

            if ($weight >= 0.12) {
                $found[] = ['sale' => $one, 'weight' => $weight];
            }
        }

        usort($found, fn (array $a, array $b): int => [$b['weight'], $a['sale']->id] <=> [$a['weight'], $b['sale']->id]);

        return array_slice($found, 0, self::MOST);
    }

    /** @param Facts $facts */
    private function weight(Sale $one, array $facts, CarbonImmutable $on): float
    {
        $apart = fn (?int $a, ?int $b, float $each, float $unknown): float => $a === null || $b === null ? $unknown : $each ** abs($a - $b);
        $weight = exp(-$one->sold_on->diffInDays($on) / 540) * ($one->suburb === $facts['suburb'] ? 1 : 0.6);

        if ($facts['kind'] !== 'land') {
            $weight *= $apart($one->beds, $facts['beds'], 0.45, 0.6) * $apart($one->baths, $facts['baths'], 0.85, 0.9) * $apart($one->cars, $facts['cars'], 0.95, 0.97);
        }

        if ($facts['kind'] !== 'unit') {
            $weight *= $one->land === null || $facts['land'] === null || $one->land < 1 || $facts['land'] < 1 ? 0.65 : exp(-1.4 * abs(log($one->land / $facts['land'])));
        }

        return $weight;
    }

    /** @param list<array{sale: Sale, weight: float}> $found */
    private function at(array $found, float $part): float
    {
        usort($found, fn (array $a, array $b): int => $a['sale']->price <=> $b['sale']->price);
        $goal = array_sum(array_column($found, 'weight')) * $part;
        $sum = $last = 0.0;

        foreach ($found as $one) {
            $sum += $one['weight'];
            $last = (float) $one['sale']->price;

            if ($sum >= $goal) {
                return $last;
            }
        }

        return $last;
    }

    /** Nobody should read more into it than there is. */
    private function round(float $price, string $way): int
    {
        $step = $price < 1_000_000 ? 5_000 : ($price < 3_000_000 ? 10_000 : 50_000);

        return (int) (match ($way) {
            'floor' => floor($price / $step), 'ceil' => ceil($price / $step), default => round($price / $step)
        } * $step);
    }

    /**
     * @param  Facts  $facts
     * @return Used
     */
    private function show(Sale $one, array $facts, CarbonImmutable $on): array
    {
        $why = [];

        if ($facts['kind'] !== 'land' && $one->beds !== null && $facts['beds'] !== null) {
            $by = $one->beds - $facts['beds'];
            $why[] = $by === 0 ? 'Same beds' : abs($by).($by > 0 ? ' more' : ' less').(abs($by) === 1 ? ' bed' : ' beds');
        }

        if ($facts['kind'] !== 'unit' && $one->land > 0 && $facts['land'] > 0) {
            $by = (int) round(($one->land - $facts['land']) * 100 / $facts['land']);
            $why[] = abs($by) <= 10 ? 'Similar land' : abs($by).'% '.($by > 0 ? 'more' : 'less').' land';
        }

        $months = (int) $one->sold_on->diffInMonths($on);
        $why[] = $months < 1 ? 'Sold this month' : 'Sold '.$months.($months === 1 ? ' month' : ' months').' ago';
        $one->suburb === $facts['suburb'] || $why[] = 'Suburb beside it';

        return ['id' => $one->id, 'address' => $one->address, 'price' => $one->price, 'soldOn' => $one->sold_on->toDateString(), 'kind' => $one->kind, 'beds' => $one->beds, 'baths' => $one->baths, 'cars' => $one->cars, 'land' => $one->land, 'why' => $why, 'from' => $one->file->publisher ?? 'Social Real Estate', 'listing' => $one->listing_id];
    }

    /** @return list<string> */
    private function beside(string $slug): array
    {
        $suburb = $this->places->named([$slug])[$slug] ?? null;

        // Six kilometres. One degree north is 111 of them.
        return $this->near[$slug] ??= $suburb === null ? [] : array_values(array_map(fn (Suburb $one): string => $one->slug, array_filter($this->places->near($suburb, 8), fn (Suburb $one): bool => sqrt((($one->lat - $suburb->lat) * 111) ** 2 + (($one->lng - $suburb->lng) * 88) ** 2) <= 6)));
    }
}
