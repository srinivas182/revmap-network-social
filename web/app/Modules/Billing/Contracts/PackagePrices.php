<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** What the package of a home cost at the start, at its full price. */
interface PackagePrices
{
    /**
     * @param  list<int>  $listingIds
     * @return array<int, int> home => cents with GST; a home without a package is left out
     */
    public function full(array $listingIds): array;
}
