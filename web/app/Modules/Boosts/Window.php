<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Places\Contracts\PlaceFinder;

final readonly class Window implements EarlyHomes
{
    public function __construct(private PublicHomes $homes, private Early $early, private PlaceFinder $places) {}

    public function closed(int $listingId): ?array
    {
        $home = $this->early->isOn() ? $this->homes->early($listingId) : null;
        $opens = $home === null ? null : $this->opens($listingId);

        // The suburb and the day, and never the street, the price or a photo.
        return $home === null || $opens === null ? null : ['suburb' => $home->suburb, 'opens' => $opens, 'slug' => $this->places->slug($home->suburb, $home->state, $home->postcode)];
    }

    public function opens(int $listingId): ?string
    {
        return Phase::query()->find($listingId)?->early_until->toIso8601String();
    }
}
