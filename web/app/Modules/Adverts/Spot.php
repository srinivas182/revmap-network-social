<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

/** The places on a property page: four on the page, two in the photo view. No advert stands between the photos and the facts, or between two photos. */
enum Spot: int
{
    case PageEnd = 1;
    case Middle = 2;
    case RightTop = 3;
    case RightBelow = 4;
    case PhotoList = 5;
    case LastPhoto = 6;

    /** Shown in turn, so no advertiser waits behind another. */
    public const SHARED_BY = 3;

    public function label(): string
    {
        return match ($this) {
            self::PageEnd => 'End of the page', self::Middle => 'Middle of the page', self::RightTop => 'Right side, top', self::RightBelow => 'Right side, below',
            self::PhotoList => 'In the photo list', self::LastPhoto => 'After the last photo',
        };
    }

    public function isStrip(): bool
    {
        return $this === self::PageEnd || $this === self::Middle;
    }
}
