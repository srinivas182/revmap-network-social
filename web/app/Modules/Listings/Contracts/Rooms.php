<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** The smaller numbers of a home, beside beds, baths and cars. Kept together, because most homes have only some. */
final class Rooms
{
    public const NAMES = ['toilets' => 'Toilets', 'ensuites' => 'Ensuites', 'living' => 'Living areas', 'garages' => 'Garage spaces', 'carports' => 'Carport spaces', 'open' => 'Open car spaces', 'energy' => 'Energy rating'];

    /**
     * @param  array<string, mixed>|null  $rooms
     * @return list<array{label: string, value: string}> what a page shows
     */
    public static function said(?array $rooms): array
    {
        $said = [];

        foreach (self::NAMES as $key => $label) {
            $value = $rooms[$key] ?? null;

            if (is_numeric($value) && (float) $value > 0) {
                $said[] = ['label' => $label, 'value' => $key === 'energy' ? "{$value} stars" : (string) $value];
            }
        }

        return $said;
    }
}
