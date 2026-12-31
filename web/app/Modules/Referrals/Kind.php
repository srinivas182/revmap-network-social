<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

/** What the person wants. A buyer and a tenant go to an agent at once. A seller and an investor go to SRE first. */
enum Kind: string
{
    case Buyer = 'buyer';
    case Tenant = 'tenant';
    case Seller = 'seller';
    case Investor = 'investor';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function help(): string
    {
        return match ($this) {
            self::Buyer => 'Looks for a home to buy. Goes to the agent you choose.',
            self::Tenant => 'Looks for a home to rent. Goes to the agent you choose.',
            self::Seller => 'Wants to sell a home. Goes to SRE first, then to an agent.',
            self::Investor => 'Owns a home, a shop or an office, and wants to let it. Goes to SRE first, then to an agent.',
        };
    }

    public function goesToSre(): bool
    {
        return $this === self::Seller || $this === self::Investor;
    }
}
