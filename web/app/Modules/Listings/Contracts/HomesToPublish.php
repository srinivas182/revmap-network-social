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
     * @return list<array{id: int, address: string, rental: bool, kind: string, kindLabel: string, value: int|null, price: string, photo: string|null, missing: list<string>, fromCrm: bool}>
     */
    public function waiting(User $user, ?RoleContext $role, ?array $ids = null): array;

    /** The price or weekly rent in dollars. */
    public function value(int $id): ?int;

    /** @param list<int> $ids
     * @return array<int, string>
     */
    public function addresses(array $ids): array;
}
