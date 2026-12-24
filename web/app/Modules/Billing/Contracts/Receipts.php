<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** What was really paid. The events "billing.received" and "billing.changed" say when to look. */
interface Receipts
{
    public function find(int $billId): ?Receipt;

    /** @return list<Receipt> oldest first */
    public function between(CarbonImmutable $from, CarbonImmutable $to, string $kind, int $most = 500): array;

    /** The first day this customer paid for this kind of thing. */
    public function firstPaid(int $payerId, string $kind): ?CarbonImmutable;
}
