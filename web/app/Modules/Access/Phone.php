<?php

declare(strict_types=1);

namespace App\Modules\Access;

final class Phone
{
    /** Turns 0412 345 678 into +61412345678. Null when it is not an Australian mobile. */
    public static function tidy(string $phone): ?string
    {
        $digits = (string) preg_replace('/[^\d+]/', '', $phone);

        return preg_match('/^(?:\+?61|0)?(4\d{8})$/', $digits, $match) === 1 ? '+61'.$match[1] : null;
    }
}
