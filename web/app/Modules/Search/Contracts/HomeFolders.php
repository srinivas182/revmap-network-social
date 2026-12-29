<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use App\Models\User;

/** One folder for one home, with the papers that the agent gives to people who ask. */
interface HomeFolders
{
    /**
     * Finds or makes the folder of this home, and puts the papers in that are not there yet.
     *
     * @param  list<array{source: string, name: string, mime: string, size: int, bytes: string, tag: string}>  $papers
     * @return int the folder
     */
    public function put(User $user, int $listingId, string $name, array $papers): int;
}
