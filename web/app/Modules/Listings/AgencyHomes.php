<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\AgencyListings;
use Illuminate\Database\Eloquent\Builder;

final class AgencyHomes implements AgencyListings
{
    public function active(int $agencyId): array
    {
        return $this->fromCrm($agencyId)->where('status', Status::Active->value)->get()->mapWithKeys(fn (Listing $one): array => [(string) $one->external_id => $one->address()])->all();
    }

    public function needing(int $agencyId, int $most = 50): array
    {
        $found = [];

        foreach ($this->fromCrm($agencyId)->whereIn('status', Status::live())->with('media')->lazyById(200) as $home) {
            if (($missing = $home->missing()) !== []) {
                $found[] = ['id' => $home->id, 'address' => $home->address() ?: 'No address yet', 'missing' => $missing];
            }

            if (count($found) === $most) {
                break;
            }
        }

        return $found;
    }

    /** @return Builder<Listing> */
    private function fromCrm(int $agencyId): Builder
    {
        return Listing::query()->where('agency_id', $agencyId)->whereNotNull('external_id');
    }
}
