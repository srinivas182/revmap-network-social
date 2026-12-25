<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use Illuminate\Support\Facades\DB;

final class ListingsFigures implements ProvidesFigures
{
    public function figures(array $months): array
    {
        return [
            new Figure('Growth', 'Homes that went live', Months::of(DB::table('listings')->whereNotNull('published_at'), 'published_at', $months), 'Listings', href: '/admin/listings'),
            new Figure('Growth', 'Homes sold', Months::of(DB::table('listings')->where('status', 'sold')->whereNotNull('sold_on'), 'sold_on', $months, isDay: true), 'Listings', href: '/admin/listings'),
            new Figure('Growth', 'People who looked at a home', Months::of(DB::table('listing_views'), 'day', $months, 'sum(people)', true), 'Pages of homes, one person once a day', href: '/admin/listings'),
        ];
    }

    public function checks(): array
    {
        return [];
    }
}
