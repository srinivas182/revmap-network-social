<?php

declare(strict_types=1);

namespace App\Modules\Billing;

enum Kind: string
{
    case Listing = 'listing';
    case Credits = 'credits';
    case Advert = 'advert';
    case Boost = 'boost';
    case Featured = 'featured';
    case Early = 'early';

    /** Sold for a number of days, with one price. */
    public function isForDays(): bool
    {
        return in_array($this, [self::Boost, self::Featured, self::Early], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Listing => 'Listing package', self::Credits => 'AI credits', self::Advert => 'Local advert', self::Boost => 'Boost', self::Featured => 'Featured home', self::Early => 'Early Access',
        };
    }
}
