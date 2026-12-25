<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;

final readonly class Owners implements HomeOwners
{
    public function __construct(private Features $features) {}

    public function sells(int $userId, int $listingId): bool
    {
        return in_array($userId, $this->of($listingId), true);
    }

    public function homes(int $userId): array
    {
        return array_values(Seller::query()->where(['user_id' => $userId, 'status' => 'active'])->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function of(int $listingId): array
    {
        return array_values(Seller::query()->where(['listing_id' => $listingId, 'status' => 'active'])->whereNotNull('user_id')->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function readers(int $listingId): array
    {
        if (! $this->features->enabled('module.sellers') || ! DB::table('seller_homes')->where(['listing_id' => $listingId, 'may_read' => true])->exists()) {
            return [];
        }

        return $this->of($listingId);
    }
}
