<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use App\Models\User;

/** The folders with homes that people keep, alone or together. */
interface SharedFolders
{
    /** Puts a home in the first folder of this person, unless it is in one already. */
    public function keep(User $user, int $listingId): void;

    /** @return list<int> other people who see this home in the same folder */
    public function mates(User $user, int $listingId): array;

    /** @return list<int> homes in all folders of this person, the newest first */
    public function homes(User $user, int $most): array;

    /** @return list<int> homes for sale, the oldest first, for samples */
    public function forSale(int $most): array;
}
