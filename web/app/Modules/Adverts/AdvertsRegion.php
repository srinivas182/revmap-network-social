<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Illuminate\Support\Facades\DB;

final readonly class AdvertsRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        return [new Step('adverts', 'Local businesses with an advert', DB::table('adverts')->whereIn('postcode', $area->postcodes)->whereIn('status', ['live'])->distinct()->count('user_id'), $area->goals['adverts'], 'A mortgage broker, a removalist, a cleaner.', '/admin/adverts/places', order: 44)];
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
