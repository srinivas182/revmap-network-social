<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

/**
 * The places for a local business. Six on the page of a home for sale or rent, and the same six for a stay, with a price of
 * their own. No advert stands between the photos and the facts, between two photos, or near the button to book.
 */
enum Spot: int
{
    case PageEnd = 1;
    case Middle = 2;
    case RightTop = 3;
    case RightBelow = 4;
    case PhotoList = 5;
    case LastPhoto = 6;
    case StayEnd = 11;
    case StayMiddle = 12;
    case StayRightTop = 13;
    case StayRightBelow = 14;
    case StaySearch = 15;
    case StayRooms = 16;

    /** Shown in turn, so no advertiser waits behind another. */
    public const SHARED_BY = 3;

    /** What lies between a place at a home and the same place at a stay. */
    private const STAY = 10;

    public function label(): string
    {
        return match ($this) {
            self::PageEnd => 'End of the page', self::Middle => 'Middle of the page', self::RightTop => 'Right side, top', self::RightBelow => 'Right side, below',
            self::PhotoList => 'In the photo list', self::LastPhoto => 'After the last photo',
            self::StayEnd => 'Stays, end of the page', self::StayMiddle => 'Stays, under the photos', self::StayRightTop => 'Stays, right side, top', self::StayRightBelow => 'Stays, right side, below',
            self::StaySearch => 'Stays, between homes in a search', self::StayRooms => 'Stays, after the last room',
        };
    }

    public function isStrip(): bool
    {
        return in_array($this, [self::PageEnd, self::Middle, self::StayEnd, self::StayMiddle], true);
    }

    public function isStay(): bool
    {
        return $this->value > self::STAY;
    }

    /** The same place on the other kind of page. */
    public function twin(): self
    {
        return self::from($this->value + ($this->isStay() ? -self::STAY : self::STAY));
    }

    /** @return list<self> */
    public static function of(bool $stays): array
    {
        return array_values(array_filter(self::cases(), fn (self $one): bool => $one->isStay() === $stays));
    }

    /** @return list<int> */
    public static function values(bool $stays): array
    {
        return array_map(fn (self $one): int => $one->value, self::of($stays));
    }
}
