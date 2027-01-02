<?php

declare(strict_types=1);

namespace App\Modules\People;

/** The government's own rule for a valid ABN: weighted digits divide by 89. */
final class Abn
{
    private const WEIGHTS = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];

    /** As people write it: 51 824 753 556. */
    public static function spaced(string $abn): string
    {
        return trim(substr($abn, 0, 2).' '.implode(' ', str_split(substr($abn, 2), 3)));
    }

    /** Returns the 11 digits, or null when they cannot be an ABN. */
    public static function tidy(string $abn): ?string
    {
        $digits = (string) preg_replace('/\D/', '', $abn);

        if (strlen($digits) !== 11 || $digits[0] === '0') {
            return null;
        }

        $sum = 0;

        foreach (self::WEIGHTS as $place => $weight) {
            $sum += ((int) $digits[$place] - ($place === 0 ? 1 : 0)) * $weight;
        }

        return $sum % 89 === 0 ? $digits : null;
    }
}
