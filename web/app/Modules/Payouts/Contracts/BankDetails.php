<?php

declare(strict_types=1);

namespace App\Modules\Payouts\Contracts;

/** Whether a member told us where their money goes. Never the account itself, only its last digits. */
interface BankDetails
{
    /** @return array{status: string, end: string, reason: string|null}|null null before they told us */
    public function of(int $userId): ?array;
}
