<?php

declare(strict_types=1);

namespace App\Platform\Overview;

use App\Models\User;
use App\Platform\Roles\RoleContext;

/** A module can add its own numbers and jobs to the first page of an agent, an agency or a business. */
interface ProvidesToday
{
    /** @return list<Kpi> */
    public function kpis(User $user, RoleContext $role): array;

    /** @return list<Task> what this person should do now; priority 1 comes first */
    public function tasks(User $user, RoleContext $role): array;
}
