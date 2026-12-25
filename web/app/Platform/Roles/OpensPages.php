<?php

declare(strict_types=1);

namespace App\Platform\Roles;

use App\Models\User;

/** A module says whether a page of one home, lead or offer belongs to the role in use. */
interface OpensPages
{
    /** Null when it cannot say: then the page itself decides. */
    public function mayOpen(User $user, int $id): ?bool;
}
