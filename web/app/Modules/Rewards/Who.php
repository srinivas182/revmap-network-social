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
    case Fourth = 'fourth';
    case Fifth = 'fifth';
    case Sixth = 'sixth';
    case Sharer = 'sharer';

    public function label(): string
    {
        return match ($this) {
            self::Sre => 'Social Real Estate', self::Introducer => 'Who introduced the customer', self::Second => 'Who introduced that person', self::Third => 'Two steps higher', self::Fourth => 'Three steps higher', self::Fifth => 'Four steps higher', self::Sixth => 'Five steps higher', self::Sharer => 'People who shared the home',
        };
    }

    /** The one who introduced them, and five levels. */
    public const LEVELS = 6;

    /** How many introductions away. */
    public function level(): int
    {
        return match ($this) {
            self::Introducer => 1, self::Second => 2, self::Third => 3, self::Fourth => 4, self::Fifth => 5, self::Sixth => 6, default => 0,
        };
    }
}
