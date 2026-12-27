<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Until when a home may use the package that was paid for it. */
interface PackageLife
{
    /**
     * @param  list<int>  $listingIds
     * @return array<int, array{name: string, byOwner: bool, until: string|null, days: int, rest: int}> home => its package. days: how long an agent may bring it back. rest: cents that are still to pay when it comes back
     */
    public function of(array $listingIds): array;

    /** Months that an owner may use a package they paid. Null while owners cannot buy one here. */
    public function ownerMonths(): ?int;
}
