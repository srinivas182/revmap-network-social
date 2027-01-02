<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

/** The invoices of one home, for its own page. */
interface HomeBills
{
    /**
     * Only what this person may read on the page Invoices too. The newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function of(User $user, int $listingId): array;
}
