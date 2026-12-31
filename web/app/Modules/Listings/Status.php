<?php

declare(strict_types=1);

namespace App\Modules\Listings;

/** The life of a listing. Every move not named here is refused. */
enum Status: string
{
    case Draft = 'draft';
    case EarlyAccess = 'early_access';
    case ComingSoon = 'coming_soon';
    case Active = 'active';
    case UnderOffer = 'under_offer';
    case Sold = 'sold';
    case Let = 'let';
    case OffMarket = 'off_market';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::EarlyAccess => 'Early Access', self::ComingSoon => 'Coming soon', self::UnderOffer => 'Under offer',
            self::OffMarket => 'Off market', default => ucfirst($this->value),
        };
    }

    /** @return list<self> */
    public function next(bool $rental): array
    {
        $end = $rental ? self::Let : self::Sold;

        return match ($this) {
            self::Draft => [self::Active, self::ComingSoon, self::EarlyAccess],
            self::EarlyAccess => [self::ComingSoon, self::Active, self::UnderOffer, $end, self::OffMarket, self::Withdrawn],
            self::ComingSoon => [self::Active, self::UnderOffer, $end, self::OffMarket, self::Withdrawn],
            self::Active => [self::UnderOffer, $end, self::OffMarket, self::Withdrawn],
            self::UnderOffer => [self::Active, $end, self::OffMarket, self::Withdrawn],
            self::Sold => [],
            // Let is over. To rent it out again it starts as a draft, with a new package.
            self::Let => [self::Draft],
            self::OffMarket, self::Withdrawn => [self::Active, self::Draft],
        };
    }

    public function isPublic(): bool
    {
        return in_array($this, [self::ComingSoon, self::Active, self::UnderOffer, self::Sold, self::Let], true);
    }

    /** @return list<string> */
    public static function live(): array
    {
        return [self::EarlyAccess->value, self::ComingSoon->value, self::Active->value, self::UnderOffer->value];
    }
}
