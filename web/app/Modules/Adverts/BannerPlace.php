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

    public function label(): string
    {
        return match ($this) {
            self::Search => 'Search, between the homes', self::Middle => 'Page of a home, below Inspection', self::Floor => 'Page of a home, below Floor Plan', self::Side => 'Page of a home, right side',
        };
    }

    public function size(): string
    {
        return $this === self::Side ? 'Best at 600 x 500' : 'Best at 1200 x 300';
    }
}
