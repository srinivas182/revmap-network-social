<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

/** An invoice for something that was agreed, not chosen from the shop. It is paid from the Billing page, and never by itself from a saved card. */
interface Invoices
{
    /**
     * @param  int|null  $agencyId  the agency pays it; without one, the person does
     * @param  int  $cents  with GST
     * @param  int  $days  until it is due
     * @return int|null the bill, or null while SRE cannot write a proper invoice
     */
    public function raise(User $user, ?int $agencyId, string $agencyName, string $words, int $cents, int $subjectId, int $days): ?int;

    /** Takes back one that nobody paid. False when it is paid, or being paid now. */
    public function cancel(int $billId): bool;
}
