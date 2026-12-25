<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ListingsRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        $homes = DB::table('listings')->whereIn('postcode', $area->postcodes)->whereIn('status', ['active', 'under_offer', 'coming_soon']);
        $all = (clone $homes)->count();
        $good = (clone $homes)->whereRaw("(select count(*) from listing_media where listing_id = listings.id and kind = 'photo' and status = 'ready') >= 5")->count();

        return [
            new Step('homes', 'Homes for sale or rent', $all, $area->goals['homes'], 'Buyers come back when there is something to see.', '/admin/listings', true, 30),
            new Step('photos', 'Homes with five photos or more', $good, (int) ceil($all * 0.8), 'Eight of ten homes should have them.', '/admin/listings', order: 32),
        ];
    }

    public function agencies(Area $area, ?array $agencies): array
    {
        return DB::table('listings')->whereNotNull('published_at')->when($agencies === null, fn (Builder $query) => $query->whereIn('postcode', $area->postcodes))->when($agencies !== null, fn (Builder $query) => $query->whereIn('agency_id', $agencies ?? []))
            ->whereNotNull('agency_id')->selectRaw('agency_id, min(published_at) as at')->groupBy('agency_id')->pluck('at', 'agency_id')->map(fn (mixed $at): string => (string) $at)->all();
    }

    public function heading(): string
    {
        return 'First home live';
    }
}
