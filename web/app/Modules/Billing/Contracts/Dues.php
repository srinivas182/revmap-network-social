<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

/** A subscription: paid on Stripe's page the first time, and from the same card after that. It says "billing.paid" or "billing.dropped". */
interface Dues
{
    /** @return string the address of the page to pay */
    public function page(User $user, ?int $agencyId, string $name, string $words, int $cents, int $subjectId, string $back, string $kind = 'member'): string;

    /**
     * Takes the next payment from the card that was used before. False when there is no card to use.
     *
     * @param  int|null  $cardOf  what was paid with that card, when it had another number
     */
    public function again(string $words, int $cents, int $subjectId, string $kind = 'member', ?int $cardOf = null): bool;
}
