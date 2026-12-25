<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

/** Finds numbers that AI made up. */
final class Numbers
{
    /** @return list<string> numbers in the text that the facts do not have */
    public static function madeUp(string $text, string $facts): array
    {
        return array_values(array_diff(self::in($text), self::in($facts)));
    }

    /** @return list<string> money and percentages in the text that the facts do not have. They change, so general knowledge may never state them */
    public static function madeUpMoney(string $text, string $facts): array
    {
        preg_match_all('/\$\s?(\d[\d,]*(?:\.\d+)?)|(\d[\d,]*(?:\.\d+)?)\s?(?:%|per ?cent|dollars|million|thousand)/i', $text, $found);
        $said = array_map(fn (string $one): string => str_replace(',', '', $one), array_filter([...$found[1], ...$found[2]]));

        return array_values(array_diff($said, self::in($facts)));
    }

    /** @return list<string> */
    private static function in(string $words): array
    {
        preg_match_all('/\d+(?:\.\d+)?/', str_replace(',', '', $words), $found);

        return array_values(array_unique($found[0]));
    }
}
