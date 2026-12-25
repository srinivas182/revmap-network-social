<?php

declare(strict_types=1);

namespace App\Platform\Overview;

use App\Models\User;
use App\Platform\Roles\RoleContext;

/** A module can add a graph, a goal or homes to the first page of a role. */
interface ProvidesPanels
{
    /** @return list<Panel> */
    public function panels(User $user, RoleContext $role): array;
}
