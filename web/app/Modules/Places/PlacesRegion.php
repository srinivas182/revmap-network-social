<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Illuminate\Support\Facades\DB;

final readonly class PlacesRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        $count = fn (string $table): int => DB::table($table)->whereIn('postcode', $area->postcodes)->count();

        return [
            new Step('suburbs', 'Suburbs we know', DB::table('place_suburbs')->whereIn('postcode', $area->postcodes)->distinct()->count('postcode'), count($area->postcodes), 'Search and the map need a suburb for each postcode.', '/admin/addresses', true, 10),
            new Step('addresses', 'Addresses loaded', DB::query()->fromSub(DB::table('place_addresses')->select('postcode')->whereIn('postcode', $area->postcodes)->limit(100_000), 'found')->count(), 1000, 'Then an agent types a few letters and picks the address.', '/admin/addresses', order: 12),
            new Step('schools', 'Schools loaded', $count('place_schools'), 1, 'Families search by school.', '/admin/schools', order: 14),
        ];
    }

    public function agencies(Area $area, ?array $agencies): array
    {
        return [];
    }

    public function heading(): ?string
    {
        return null;
    }
}
