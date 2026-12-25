<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use App\Models\User;
use App\Platform\Roles\Role;

/** Lets other modules ask about, and add, a person's roles. */
interface Memberships
{
    public function join(User $user, Role $role): void;

    public function needsTwoSteps(User $user): bool;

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
