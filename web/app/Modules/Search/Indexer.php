<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Modules\Billing\Contracts\PackagePrices;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Search\Contracts\SearchEngine;
use Illuminate\Support\Facades\DB;

/** Keeps the search table the same as the listings. It always reads the listing as it is now, so the order of events does not matter. */
final class Indexer
{
    public function __construct(private readonly PublicHomes $homes, private readonly PlaceFinder $places, private readonly SearchEngine $engine, private readonly PackagePrices $packages) {}

    /** @return bool whether people can see the home */
    public function refresh(int $listingId): bool
    {
        return DB::transaction(function () use ($listingId): bool {
            // Two changes at the same moment must not write the older one last.
            DB::select('select pg_advisory_xact_lock(?, ?)', [5_001, $listingId % 2_000_000_000]);
            $home = $this->homes->find($listingId);
            $early = $this->homes->early($listingId);
            $early === null ? $this->engine->early()->remove($listingId) : $this->put($this->engine->early(), $early);

            // A person with a key may have caused this change. Their key never puts the home in search.
            if ($home === null || $home->status === 'early_access') {
                $this->engine->remove($listingId);

                return false;
            }

            $this->put($this->engine, $home);

            return true;
        });
    }

    private function put(SearchEngine $engine, PublicHome $home): void
    {
        $place = $this->places->locate($home->unit, $home->number, $home->street, $home->suburb, $home->state, $home->postcode);
        $engine->put($home, $place['lat'] ?? null, $place['lng'] ?? null, $place['exact'] ?? false, $this->packages->isBasic($home->id));
    }
}
