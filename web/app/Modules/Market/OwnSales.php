<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Places\Contracts\PlaceFinder;

/** Homes that sold on Social Real Estate, when the agent shows the price to everyone. */
final readonly class OwnSales
{
    public function __construct(private PublicHomes $homes, private PlaceFinder $places) {}

    public function refresh(int $listingId): void
    {
        $home = $this->homes->find($listingId);
        $kind = $home === null ? null : Sale::kindOf($home->kind, $home->category);

        // The price was hidden, or the home went back on the market. Then the sale is not ours to show.
        if ($home === null || $home->market !== 'sold' || $home->price === null || $home->endedOn === null || $kind === null) {
            Sale::query()->where('listing_id', $listingId)->delete();

            return;
        }

        Sale::query()->updateOrCreate(['listing_id' => $listingId], [
            'same' => Sale::mark($home->unit, $home->number, $home->street, $home->postcode, $home->price), 'address' => (string) $home->card['address'], 'suburb' => $this->places->slug($home->suburb, $home->state, $home->postcode), 'state' => $home->state, 'postcode' => $home->postcode,
            'kind' => $kind, 'price' => $home->price, 'sold_on' => $home->endedOn, 'land' => $home->land, 'beds' => $home->beds, 'baths' => $home->baths, 'cars' => $home->cars,
        ]);
    }
}
