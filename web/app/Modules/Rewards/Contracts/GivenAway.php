<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Contracts;

/** What goes to members from the payments for one home. */
interface GivenAway
{
    /** In cents, also what is still pending. */
    public function forHome(int $listingId): int;
}
