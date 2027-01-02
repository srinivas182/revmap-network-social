<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** What the package of a home is, and what it cost at the start, at its full price. */
interface PackagePrices
{
    /** So many photos show on the page of a home with a Basic package. */
    public const BASIC_PHOTOS = 2;

    /**
     * @param  list<int>  $listingIds
     * @return array<int, int> home => cents with GST; a home without a package is left out
     */
    public function full(array $listingIds): array;

    /** A Basic package: a small card under the other homes, and no boost. */
    public function isBasic(int $listingId): bool;
}
