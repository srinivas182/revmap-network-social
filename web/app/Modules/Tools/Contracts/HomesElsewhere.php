<?php

declare(strict_types=1);

namespace App\Modules\Tools\Contracts;

use App\Models\User;

/** Homes that are not on SRE, which people keep in their folders beside the ones that are. */
interface HomesElsewhere
{
    /**
     * @param  list<int>  $folderIds  folders this person may open; the caller has checked that
     * @return array<int, list<array{at: string, address: string, link: string|null, price: string, photo: string|null, score: float|null, by: string, mine: bool}>> folder => homes
     */
    public function in(User $user, array $folderIds): array;
}
