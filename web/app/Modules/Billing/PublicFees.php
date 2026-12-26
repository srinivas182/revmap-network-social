<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\SellingFees;
use App\Modules\Rewards\Contracts\BonusPlan;

final readonly class PublicFees implements SellingFees
{
    public function __construct(private PublicPrices $prices, private BonusPlan $plan) {}

    public function forSale(int $price): array
    {
        return array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'now' => $one['now'], 'full' => $one['full'], 'shared' => $this->plan->raise($one['full'] - (int) round($one['full'] / 11), null)], array_filter($this->prices->packages($price, 1), fn (array $one): bool => ! $one['rental'])));
    }
}
