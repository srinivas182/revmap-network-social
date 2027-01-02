<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\PackagePrices;

final class FullPrices implements PackagePrices
{
    public function full(array $listingIds): array
    {
        return $listingIds === [] ? [] : FeePlan::query()->whereIn('listing_id', $listingIds)->where('total', '>', 0)->orderBy('id')->pluck('total', 'listing_id')->map(fn (mixed $one): int => (int) $one)->all();
    }
}
