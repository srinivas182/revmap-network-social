<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Modules\Tools\Contracts\BuyerTotals;
use App\Platform\Features\Features;
use Illuminate\Support\Collection;

final readonly class Totals implements BuyerTotals
{
    public function __construct(private Features $features) {}

    public function of(int $listingId): ?array
    {
        if (! $this->features->enabled('tools.checks')) {
            return null;
        }

        $checks = HomeCheck::query()->where(['listing_id' => $listingId, 'counts' => true])->limit(2000)->get()->filter(fn (HomeCheck $one): bool => $one->score() !== null);

        // How many there are so far is not told either: one more today would be the visitor of today.
        if ($checks->count() < self::ENOUGH) {
            return ['isEnough' => false, 'score' => null, 'people' => null, 'parts' => [], 'liked' => [], 'worries' => []];
        }

        $things = self::things($checks);
        $parts = [];

        foreach (Items::PARTS as $part => ['title' => $title]) {
            $scores = $checks->map(fn (HomeCheck $one): ?float => $one->parts()[$part])->filter(fn (?float $score): bool => $score !== null);
            $scores->count() >= self::ENOUGH && $parts[$title] = round((float) $scores->avg(), 1);
        }

        arsort($things);
        $name = fn (string $key): string => Items::all()[$key][1];

        return [
            'isEnough' => true, 'score' => round((float) $checks->avg(fn (HomeCheck $one): float => (float) $one->score()), 1), 'people' => $checks->count(), 'parts' => $parts,
            'liked' => array_map($name, array_slice(array_keys(array_filter($things, fn (float $score): bool => $score >= 4)), 0, 3)), 'worries' => array_map($name, array_slice(array_keys(array_reverse(array_filter($things, fn (float $score): bool => $score <= 2.6), true)), 0, 3)),
        ];
    }

    /**
     * @param  Collection<int, HomeCheck>  $checks
     * @return array<string, float> thing => its middle, only when enough people marked it
     */
    public static function things(Collection $checks): array
    {
        $marks = [];

        foreach ($checks as $check) {
            foreach ($check->items as $key => $one) {
                isset(Items::all()[$key]) && is_int($one['mark'] ?? null) && $marks[$key][] = $one['mark'];
            }
        }

        return array_map(fn (array $some): float => round(array_sum($some) / count($some), 1), array_filter($marks, fn (array $some): bool => count($some) >= self::ENOUGH));
    }
}
