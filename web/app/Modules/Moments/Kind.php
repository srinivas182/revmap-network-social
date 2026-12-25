<?php

declare(strict_types=1);

namespace App\Modules\Moments;

enum Kind: string
{
    case Sold = 'sold';
    case Bought = 'bought';
    case Brought = 'brought';
    case Leased = 'leased';
    case Listed = 'listed';
    case Open = 'open';
    case Saves = 'saves';
    case Auction = 'auction';
    case Goal = 'goal';
    case Month = 'month';

    public function label(): string
    {
        return match ($this) {
            self::Sold => 'A home is sold', self::Bought => 'You found your home', self::Brought => 'Your share brought the buyer', self::Leased => 'A home is leased', self::Listed => 'A home goes live',
            self::Open => 'The first open home', self::Saves => 'Many people saved a home', self::Auction => 'Auction today', self::Goal => 'Your group reached its goal', self::Month => 'Your month in numbers',
        };
    }

    public function tag(): string
    {
        return match ($this) {
            self::Sold => 'Just sold', self::Bought => 'New home', self::Brought => 'Found a new owner', self::Leased => 'Just leased', self::Listed => 'Just listed', self::Open => 'First open home', self::Saves => 'People love it', self::Auction => 'Auction today', self::Goal => 'Goal reached', self::Month => 'My month',
        };
    }

    public function tune(): string
    {
        return match ($this) {
            self::Sold, self::Leased, self::Goal, self::Auction, self::Month => 'proud', self::Listed, self::Open, self::Saves => 'bright', default => 'warm',
        };
    }

    /** Then the address waits for a yes from the seller. */
    public function isEnd(): bool
    {
        return in_array($this, [self::Sold, self::Bought, self::Brought, self::Leased], true);
    }
}
