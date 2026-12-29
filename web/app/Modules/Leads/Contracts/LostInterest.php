<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

use App\Models\User;

/** Somebody does not want a home any more. Their enquiry says so, and nobody calls them for nothing. */
interface LostInterest
{
    /** @return int|null the enquiry, when there is one that is still open */
    public function gone(int $homeId, User $person, string $words): ?int;
}
