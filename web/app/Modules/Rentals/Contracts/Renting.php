<?php

declare(strict_types=1);

namespace App\Modules\Rentals\Contracts;

use App\Models\User;

interface Renting
{
    /** Someone can apply for this home here, now. */
    public function takes(int $listingId, ?User $user): bool;
}
