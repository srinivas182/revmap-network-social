<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Contracts;

/** Who sells a home, as other modules may know it. */
interface HomeOwners
{
    /** @return list<int> sellers who may read new chats about this home; empty when the agent did not allow it */
    public function readers(int $listingId): array;

    /** This person sells this home, alone or with an agent. */
    public function sells(int $userId, int $listingId): bool;

    /** @return list<int> homes that this person sells, alone or with an agent */
    public function homes(int $userId): array;

    /** @return list<int> everyone who sells this home */
    public function of(int $listingId): array;
}
