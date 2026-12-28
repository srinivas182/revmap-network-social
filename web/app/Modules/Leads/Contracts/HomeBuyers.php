<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

use App\Models\User;

/** Who asked about a home, and who bought it. Only for the agent and the agency of that home. */
interface HomeBuyers
{
    /** @return array<int, string> lead => name, the newest first */
    public function asked(int $listingId): array;

    /** @param array{lead?: int|null, name?: string|null, email?: string|null, phone?: string|null} $buyer */
    public function keep(int $listingId, array $buyer, ?int $price, User $by): void;

    /** @return array{name: string, email: string|null, phone: string|null, lead: int|null}|null */
    public function of(int $listingId): ?array;
}
