<?php

declare(strict_types=1);

namespace App\Platform\Support;

/** Divides cents so the parts always add up to the whole. */
final class Cents
{
    /**
     * Each part gets its whole cents. The cents that are left go to the parts that lost most by rounding, the first one first.
     *
     * @template T of array-key
     *
     * @param  array<T, int>  $weights
     * @return array<T, int>
     */
    public static function divide(int $total, array $weights): array
    {
        $sum = array_sum($weights);

        if ($sum <= 0) {
            return array_map(fn (): int => 0, $weights);
        }

        $parts = array_map(fn (int $weight): int => intdiv($total * $weight, $sum), $weights);
        $lost = array_map(fn (int $weight): int => ($total * $weight) % $sum, $weights);
        arsort($lost);

        foreach (array_slice(array_keys($lost), 0, $total - array_sum($parts)) as $key) {
            $parts[$key]++;
        }

        return $parts;
    }

    /** "$1,250" or "$12.50". */
    public static function show(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'$'.number_format(abs($cents) / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
