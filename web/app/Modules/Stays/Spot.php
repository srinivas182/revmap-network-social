<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Places\Contracts\PlaceFinder;

/** Where a home is, roughly. We move the point by a few hundred metres and keep only that, so nobody finds the house from the map. */
final readonly class Spot
{
    public function __construct(private PlaceFinder $places) {}

    public function mark(Stay $stay): void
    {
        $at = $stay->suburb === null || $stay->state === null || $stay->postcode === null ? null : $this->places->locate($stay->unit, $stay->street_number, $stay->street, $stay->suburb, $stay->state, $stay->postcode);

        if ($at === null) {
            return;
        }

        // Chosen once by chance. A rule that somebody could work out would give the house away.
        $turn = random_int(0, 359) * M_PI / 180;
        $metres = random_int(250, 600);
        $stay->forceFill(['near_lat' => round($at['lat'] + sin($turn) * $metres / 111_000, 4), 'near_lng' => round($at['lng'] + cos($turn) * $metres / 91_000, 4)])->save();
    }
}
