<?php

declare(strict_types=1);

namespace App\Platform\Roles;

use App\Models\User;

/** Knows which roles a person holds. The People module fulfils it. */
interface RoleSource
{
    /** @return list<RoleContext> */
    public function all(User $user): array;
}
