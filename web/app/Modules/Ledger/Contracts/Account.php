<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

/** Where money stands. Together they are always zero: what customers paid is what everyone has. */
enum Account: string
{
    case Customers = 'customers';
    case Sre = 'sre';
    case Sharers = 'sharers';
    case Pending = 'pending';
    case Check = 'check';
    case Ready = 'ready';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Customers => 'Paid by customers', self::Sre => 'Kept by SRE', self::Sharers => 'Set aside for people who share', self::Pending => 'Members, pending', self::Check => 'Members, being checked', self::Ready => 'Members, available', self::Paid => 'Members, paid out',
        };
    }

    /** SRE owes this to members, now or later. */
    public function isOwed(): bool
    {
        return in_array($this, [self::Sharers, self::Pending, self::Check, self::Ready], true);
    }
}
