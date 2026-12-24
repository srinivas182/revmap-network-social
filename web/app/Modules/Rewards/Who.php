<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

/** Who can earn from a payment. */
enum Who: string
{
    case Sre = 'sre';
    case Introducer = 'introducer';
    case Second = 'second';
    case Third = 'third';
    case Sharer = 'sharer';

    public function label(): string
    {
        return match ($this) {
            self::Sre => 'Social Real Estate', self::Introducer => 'Who introduced the customer', self::Second => 'Who introduced that person', self::Third => 'One step higher', self::Sharer => 'People who shared the home',
        };
    }

    /** How many introductions away. */
    public function level(): int
    {
        return match ($this) {
            self::Introducer => 1, self::Second => 2, self::Third => 3, default => 0,
        };
    }
}
