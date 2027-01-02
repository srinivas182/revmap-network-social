<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

/** Until when a home may use the package that was paid for it. */
interface PackageLife
{
    /**
     * @param  list<int>  $listingIds
     * @return array<int, array{name: string, byOwner: bool, basic: bool, until: string|null, days: int, rest: int, rate: array{paid: int, listing: int, rest: int, used: int, back: int, day: int, days: int, each: list<int>, ends: bool, paused: bool}|null}> home => its package. basic: it can go up to a normal package. days: how long an agent may bring it back. rest: cents that are still to pay when it comes back. rate: a package that is paid in full and counted by the day, in cents
     */
    public function of(array $listingIds): array;

    /** The package that the owner of this home paid already, and that a new agent may use. Null when there is none. */
    public function paid(int $listingId): ?string;

    /**
     * What this owner paid for this home, the newest first, also after the package has ended.
     *
     * @return list<array{id: int, number: string, words: string, on: string, total: int, refunded: int, status: string}> total and refunded in cents
     */
    public function bills(User $owner, int $listingId): array;

    /** The owner stops for good. The home comes off the site, and the package ends. */
    public function stop(User $user, int $listingId): void;

    /** Months that an owner may use a package they paid. Null while owners cannot buy one here. */
    public function ownerMonths(): ?int;
}
