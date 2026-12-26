<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** What it costs to list a home for sale here, and what of it goes to people who share. */
interface SellingFees
{
    /** @return list<array{name: string, now: int, full: int, shared: int|null}> cents with GST; shared is null while no rule divides it */
    public function forSale(int $price): array;
}
