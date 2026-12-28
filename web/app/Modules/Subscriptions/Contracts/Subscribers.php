<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions\Contracts;

interface Subscribers
{
    /** False only when the free days are over, nothing is paid, and SRE can take a payment. */
    public function mayPublish(int $userId, ?int $agencyId): bool;
}
