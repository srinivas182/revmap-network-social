<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

use App\Models\User;

/** AI credits that someone gets as a thank-you, or gives to someone else. */
interface CreditGifts
{
    /** They land where this person uses AI: in the credits of the agency, or in their own. */
    public function give(User $user, ?int $agencyId, int $credits, string $note): void;

    /** Extra credits of this person's own. The free ones of each month cannot be given away. */
    public function mayGive(User $user): int;

    /** @return bool false when there are not enough */
    public function pass(User $from, User $to, ?int $toAgency, int $credits, string $toName): bool;
}
