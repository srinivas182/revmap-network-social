<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

final readonly class Window implements EarlyHomes
{
    public function __construct(private PublicHomes $homes, private Early $early, private PlaceFinder $places, private Settings $settings) {}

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

    public function plan(array $listingIds, int $early, int $soon): void
    {
        foreach ($listingIds as $id) {
            DB::table('home_phase_plans')->updateOrInsert(['listing_id' => $id], ['early_days' => $early, 'soon_days' => $soon, 'created_at' => now()]);
        }
    }

    public function usual(): array
    {
        return ['early' => (int) $this->settings->get('early.days'), 'soon' => (int) $this->settings->get('early.soon-days')];
    }
}
