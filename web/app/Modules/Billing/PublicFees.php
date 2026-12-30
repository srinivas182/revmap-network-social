<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\SellingFees;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Platform\Settings\Settings;

final readonly class PublicFees implements SellingFees
{
    public function __construct(private PublicPrices $prices, private BonusPlan $plan, private Settings $settings) {}

    public function forSale(int $price): array
    {
        return array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'now' => $one['now'], 'full' => $one['full'], 'shared' => $this->shared($one['full'])], array_filter($this->prices->packages($price, 1), fn (array $one): bool => ! $one['rental'])));
    }

    /** Only the social fee is for people who share, and it is a part of the price. */
    private function shared(int $price): ?int
    {
        $social = intdiv($price * (int) $this->settings->get('rewards.social') + 50, 100);

        return $this->plan->raise($social - (int) round($social / 11), $social, null);
    }
}
