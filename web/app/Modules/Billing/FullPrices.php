<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\PackagePrices;

final class FullPrices implements PackagePrices
{
    public function full(array $listingIds): array
    {
        // After an upgrade the plan holds only the difference, so the full price of the normal package is taken.
        return $listingIds === [] ? [] : FeePlan::query()->whereIn('listing_id', $listingIds)->where('total', '>', 0)->orderBy('id')->get(['listing_id', 'total', 'rule'])
            ->mapWithKeys(fn (FeePlan $one): array => [$one->listing_id => isset($one->rule['up']) ? (int) ($one->rule['most'] ?? $one->total) : $one->total])->all();
    }

    public function isBasic(int $listingId): bool
    {
        $plan = FeePlan::query()->where('listing_id', $listingId)->latest('id')->first();

        return $plan !== null && Rule::from($plan->rule)->campaign?->isPlain() === true;
    }
}
