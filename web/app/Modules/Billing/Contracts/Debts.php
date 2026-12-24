<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

interface Debts
{
    /** @return int cents this person still has to pay with their own money */
    public function of(User $user): int;
}
