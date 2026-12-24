<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Support\Str;

/** Writes streets one way, however a person or a CRM typed them. */
final class Words
{
    private const STREETS = [
        'st' => 'street', 'rd' => 'road', 'ave' => 'avenue', 'av' => 'avenue', 'dr' => 'drive', 'drv' => 'drive', 'ct' => 'court', 'crt' => 'court', 'cres' => 'crescent', 'cr' => 'crescent', 'cl' => 'close', 'pl' => 'place', 'hwy' => 'highway', 'pde' => 'parade', 'tce' => 'terrace',
        'ln' => 'lane', 'gr' => 'grove', 'gve' => 'grove', 'blvd' => 'boulevard', 'bvd' => 'boulevard', 'esp' => 'esplanade', 'cct' => 'circuit', 'sq' => 'square', 'bwk' => 'boardwalk',
    ];

    public static function street(string $street): string
    {
        $words = explode(' ', self::plain($street));
        $last = count($words) - 1;

        // Only the end is a street type: "St Kilda Rd" keeps its St. A direction may follow it.
        if ($last > 0 && in_array($words[$last], ['n', 's', 'e', 'w', 'north', 'south', 'east', 'west'], true)) {
            $words[$last] = ['n' => 'north', 's' => 'south', 'e' => 'east', 'w' => 'west'][$words[$last]] ?? $words[$last];
            $last--;
        }

        if ($last > 0) {
            $words[$last] = self::STREETS[$words[$last]] ?? $words[$last];
        }

        return implode(' ', $words);
    }

    public static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9\\/ -]+/', ' ', str_replace("'", '', Str::lower(Str::ascii($text))))));
    }
}
