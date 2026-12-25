<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Models\User;
use App\Platform\Roles\RoleContext;

interface RentHomes
{
    /** @return array<int, array{address: string, price: string, status: string, statusLabel: string, photo: string|null}> homes for rent of this person or agency, also those let lately */
    public function of(User $user, ?RoleContext $role): array;
}
