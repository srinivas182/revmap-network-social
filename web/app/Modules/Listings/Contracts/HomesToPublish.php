<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Models\User;
use App\Platform\Roles\RoleContext;

/** Homes that wait for a package, as the module that sells packages may see them. */
interface HomesToPublish
{
    /**
     * Drafts of this person or their agency, newest first.
     *
     * @param  list<int>|null  $ids  only these
     * @return list<array{id: int, address: string, rental: bool, kind: string, kindLabel: string, value: int|null, price: string, photo: string|null, missing: list<string>, step: string, fromCrm: bool}>
     */
    public function waiting(User $user, ?RoleContext $role, ?array $ids = null): array;

    /** The price or weekly rent in dollars. */
    public function value(int $id): ?int;

    /** What it was sold for, in dollars, when that is written down. Also when visitors may not see it. */
    public function soldFor(int $id): ?int;

    /** The rent for a year in dollars, for a commercial property that is for rent. Null for every other home. */
    public function shopRent(int $id): ?int;

    /** @param list<int> $ids
     * @return array<int, string>
     */
    public function addresses(array $ids): array;

    /**
     * The address of each home, written in one way, so the same home is known again.
     *
     * @param  list<int>  $ids
     * @return array<int, string|null>
     */
    public function places(array $ids): array;

    public function isLive(int $id): bool;

    public function isUnderOffer(int $id): bool;

    /** The home goes on with a package that was paid before. */
    public function relist(int $id, string $package, User $by, bool $early = false): void;

    /** The home has no package any more. With $takeOff it also leaves the site. */
    public function letGo(int $id, bool $takeOff): void;
}
