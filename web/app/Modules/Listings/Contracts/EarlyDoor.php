<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** Who may see a home before it is public. Another module sells and gives the keys. */
interface EarlyDoor
{
    public function mayOpen(int $listingId, ?int $userId): bool;
}
