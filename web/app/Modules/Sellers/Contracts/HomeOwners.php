<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Contracts;

/** Who sells a home, as other modules may know it. */
interface HomeOwners
{
    /** @return list<int> sellers who may read new chats about this home; empty when the agent did not allow it */
    public function readers(int $listingId): array;
}
