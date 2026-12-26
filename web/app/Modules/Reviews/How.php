<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

/** How a person dealt with the agent, from the least to the most. */
enum How: string
{
    case Visited = 'visited';
    case Rented = 'rented';
    case Bought = 'bought';
    case Let = 'let';
    case Sold = 'sold';

    /** What visitors read beside the review. */
    public function label(): string
    {
        return match ($this) {
            self::Visited => 'Visited a home', self::Rented => 'Rented a home', self::Bought => 'Bought a home', self::Let => 'Let a home', self::Sold => 'Sold a home',
        };
    }

    public function weight(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
