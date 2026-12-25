<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** What an owner without an agent still has to do before people may see the home. */
interface OwnerGate
{
    /** @return list<string> */
    public function missing(int $listingId, ?string $state): array;
}
