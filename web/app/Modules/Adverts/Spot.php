<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

/** The four places on a property page. The agent's own enquiry always comes before the right-hand ones. */
enum Spot: int
{
    case UnderPhotos = 1;
    case Middle = 2;
    case RightTop = 3;
    case RightBelow = 4;

    /** Shown in turn, so no advertiser waits behind another. */
    public const SHARED_BY = 3;

    public function label(): string
    {
        return match ($this) {
            self::UnderPhotos => 'Under the photos', self::Middle => 'Middle of the page', self::RightTop => 'Right side, top', self::RightBelow => 'Right side, below',
        };
    }

    public function isStrip(): bool
    {
        return $this === self::UnderPhotos || $this === self::Middle;
    }
}
