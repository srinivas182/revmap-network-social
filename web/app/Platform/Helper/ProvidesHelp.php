<?php

declare(strict_types=1);

namespace App\Platform\Helper;

use App\Models\User;
use App\Platform\Roles\RoleContext;

/** A module that can help a person with their own work: what it noticed, and what it can explain or write. */
interface ProvidesHelp
{
    /** @return list<Sign> */
    public function signs(User $user, RoleContext $role): array;

    /** @return list<Topic> */
    public function topics(User $user, RoleContext $role): array;
}
