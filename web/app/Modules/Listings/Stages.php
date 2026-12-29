<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\HomeStages;
use Illuminate\Support\Facades\DB;

final readonly class Stages implements HomeStages
{
    public function __construct(private Listings $listings) {}

    public function stage(int $listingId): ?string
    {
        return Listing::query()->find($listingId)?->status->value;
    }

    public function underOffer(int $listingId, bool $isUnder): bool
    {
        return DB::transaction(function () use ($listingId, $isUnder): bool {
            $home = Listing::query()->lockForUpdate()->find($listingId);

            if ($home === null || $home->fromCrm() || $home->status !== ($isUnder ? Status::Active : Status::UnderOffer)) {
                return false;
            }

            $this->listings->save($home, ['status' => $isUnder ? Status::UnderOffer : Status::Active], null, 'clock');

            return true;
        });
    }

    public function next(int $listingId, string $from, string $to): bool
    {
        return DB::transaction(function () use ($listingId, $from, $to): bool {
            $home = Listing::query()->lockForUpdate()->find($listingId);

            if ($home === null || $home->status->value !== $from) {
                return false;
            }

            // Everyone sees it as new on the day it opens for everyone.
            $this->listings->save($home, ['status' => Status::from($to), 'published_at' => now()], null, 'clock');

            return true;
        });
    }
}
