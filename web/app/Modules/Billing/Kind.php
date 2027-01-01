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
    /** Taking offers for one home. */
    case Offers = 'offers';
    /** Agreed before, not bought in the shop: what an agent pays for a seller who was sent to them. */
    case Referral = 'referral';

    /** What an agent or agency pays by the month or by the year. */
    case Member = 'member';

    /** What the owner of a holiday home pays: the month, a boost or a featured place. */
    case Stay = 'stay';

    /** Sold for a number of days, with one price. */
    public function isForDays(): bool
    {
        return in_array($this, [self::Boost, self::Featured, self::Early, self::Offers], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Listing => 'Listing package', self::Credits => 'AI credits', self::Advert => 'Local advert', self::Boost => 'Boost', self::Featured => 'Featured home', self::Early => 'Early Access', self::Offers => 'Offer plan', self::Referral => 'Referral fee', self::Member => 'Subscription', self::Stay => 'Stay',
        };
    }
}
