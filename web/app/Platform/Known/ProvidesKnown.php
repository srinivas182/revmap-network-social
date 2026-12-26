<?php

declare(strict_types=1);

namespace App\Platform\Known;

use App\Models\User;
use App\Platform\Roles\RoleContext;

interface ProvidesKnown
{
    /** @return list<Known> only people whose details this member may see now, the newest first */
    public function known(User $user, RoleContext $role): array;
}
