<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use App\Models\User;
use App\Platform\Roles\Role;
use Illuminate\Database\Eloquent\Builder;

/** Lets other modules ask about, and add, a person's roles. */
interface Memberships
{
    /** @return Builder<User> the people who use this role now; without a role, every member */
    public function with(?Role $role): Builder;

    public function join(User $user, Role $role): void;

    public function needsTwoSteps(User $user): bool;

    /**
     * The agencies where this person works in one of these roles now, after SRE said yes. 0 for a role without an agency.
     *
     * @param  list<Role>  $roles
     * @return list<int>
     */
    public function working(int $userId, array $roles): array;

    /** In this agency the person pays with the own money, and the agency does not. The owner of the agency sets it. */
    public function paysOwn(int $userId, int $agencyId): bool;

    /** The agency this person runs, by name. */
    public function owns(User $user): ?string;

    /**
     * The community group this person joined with, after a person at SRE checked it.
     *
     * @return array{name: string, abn: string}|null
     */
    public function group(User $user): ?array;

    /** Ends every role. Homes and open leads go to the owner of the agency, as when someone leaves. */
    public function endAll(User $user): void;
}
