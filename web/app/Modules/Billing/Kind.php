<?php

declare(strict_types=1);

namespace App\Modules\Billing;

enum Kind: string
{
    case Listing = 'listing';
    case Credits = 'credits';
    case Advert = 'advert';

    public function label(): string
    {
        return match ($this) {
            self::Listing => 'Listing package', self::Credits => 'AI credits', self::Advert => 'Local advert',
        };
    }
}
