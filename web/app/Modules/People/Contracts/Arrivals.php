<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use App\Models\User;
use App\Platform\Roles\Role;

/** People who come from the old website. They get the same first steps as someone who joins today. */
interface Arrivals
{
    /**
     * @param  int|null  $agencyId  the agency they work for, when it came too
     * @param  array{name: string, abn: string|null}|null  $business  makes the agency that this person runs
     * @return int|null the agency they run
     */
    public function arrive(User $user, Role $role, ?int $agencyId = null, ?array $business = null): ?int;
}
