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

    /** @return list<int> every folder this person can open now */
    public function open(User $user): array;

    /** @return list<array{id: int, name: string}> folders where this person may put something */
    public function choices(User $user): array;

    /** A folder of their own, or one they may add to. A new name makes a new folder. Null when they may not. */
    public function choose(User $user, ?int $folderId, ?string $newName = null): ?int;

    /** Puts a home in this folder, when the person may add to it. */
    public function put(User $user, int $folderId, int $listingId): void;

    /** One of their own folders with this home in it. */
    public function with(User $user, int $listingId): ?int;

    /** @return list<int> the other people who see this folder now */
    public function companions(User $user, int $folderId): array;

    /** @return list<int> homes for sale, the oldest first, for samples */
    public function forSale(int $most): array;
}
