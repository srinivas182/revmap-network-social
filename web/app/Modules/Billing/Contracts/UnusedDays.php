<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Packages that are paid in full and counted by the day. */
interface UnusedDays
{
    /** @return list<int> homes whose day rate counts today */
    public function running(): array;

    /** How much of the part that is counted by the day is not used yet: 1 at the start, 0 at the end. Null when the home has no such package. */
    public function left(int $listingId): ?float;
}
