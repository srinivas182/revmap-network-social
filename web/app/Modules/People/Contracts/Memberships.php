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
}
