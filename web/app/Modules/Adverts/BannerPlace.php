<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

/** Where a banner of SRE can stand. */
enum BannerPlace: string
{
    case Search = 'search';
    case Middle = 'middle';
    case Floor = 'floor';
    case Side = 'side';
    case StaySearch = 'stay-search';
    case StayMiddle = 'stay-middle';
    case StaySide = 'stay-side';

    public function label(): string
    {
        return match ($this) {
            self::Search => 'Search, between the homes', self::Middle => 'Page of a home, below Inspection', self::Floor => 'Page of a home, below Floor Plan', self::Side => 'Page of a home, right side',
            self::StaySearch => 'Stays search, between the homes', self::StayMiddle => 'Page of a stay, under the photos', self::StaySide => 'Page of a stay, right side',
        };
    }

    public function size(): string
    {
        return $this === self::Side || $this === self::StaySide ? 'Best at 600 x 500' : 'Best at 1200 x 300';
    }
}
