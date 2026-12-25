<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Validation\ValidationException;

/**
 * Reads a price table as people paste it from Excel.
 *
 * A package: "300,000  600" (up to this price, the fee), or "300,000  0.12  0.08" (up to this price, listing fee %, marketing bonus %).
 * Credits: one amount. An advert: "3220  90", or one amount for every postcode.
 */
final class PriceTable
{
    /** @return list<array<string, mixed>> */
    public static function read(string $text, Product $product): array
    {
        $rows = [];

        foreach (preg_split('/\R/', trim($text)) ?: [] as $index => $line) {
            $cells = array_values(array_filter(preg_split('/\t|;|\s{2,}|\s+(?=[$\d.])/', trim(str_replace([',', '$', '%'], '', $line))) ?: [], fn (string $cell): bool => $cell !== ''));

            if ($cells === [] || ($index === 0 && ! is_numeric($cells[0]))) {
                continue;
            }

            if (array_filter($cells, is_numeric(...)) !== $cells || count($cells) > 3 || min(array_map(floatval(...), $cells)) < 0) {
                self::refuse($index, 'Use numbers only');
            }

            $rows[] = match (true) {
                count($cells) === 1 => ['amount' => self::cents($cells[0], $index)],
                in_array($product->kind, [Kind::Advert, Kind::Featured], true) => ['postcode' => strlen($cells[0]) === 4 ? $cells[0] : self::refuse($index, 'A postcode has 4 numbers'), 'amount' => self::cents($cells[1], $index)],
                $product->kind !== Kind::Listing => self::refuse($index, 'This has one price'),
                count($cells) === 2 => ['upto' => (int) $cells[0], 'amount' => self::cents($cells[1], $index)],
                default => (float) $cells[1] + (float) $cells[2] <= 100 && (float) $cells[1] + (float) $cells[2] > 0 ? ['upto' => (int) $cells[0], 'list' => (float) $cells[1], 'social' => (float) $cells[2]] : self::refuse($index, 'The percentages are not right'),
            };
        }

        $rows === [] && self::refuse(0, 'Type at least one price');
        $key = in_array($product->kind, [Kind::Advert, Kind::Featured], true) ? 'postcode' : 'upto';
        $marks = array_map(fn (array $row): string => (string) ($row[$key] ?? ''), $rows);

        if (count(array_unique($marks)) !== count($marks)) {
            throw ValidationException::withMessages(['table' => 'The same '.($key === 'upto' ? 'amount' : 'postcode').' is there twice.']);
        }

        usort($rows, fn (array $a, array $b): int => ($a[$key] ?? ($key === 'upto' ? PHP_INT_MAX : 0)) <=> ($b[$key] ?? ($key === 'upto' ? PHP_INT_MAX : 0)));

        return $rows;
    }

    private static function cents(string $amount, int $index): int
    {
        $cents = (int) round((float) $amount * 100);

        return $cents === 0 || $cents >= 100 && $cents <= 10_000_000 ? $cents : self::refuse($index, 'A price is 0, or from $1 to $100,000');
    }

    private static function refuse(int $index, string $why): never
    {
        throw ValidationException::withMessages(['table' => 'Line '.($index + 1).": {$why}."]);
    }
}
