<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Illuminate\Support\Facades\DB;

final readonly class SearchRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        // A saved search belongs here when it names one of our postcodes or suburbs.
        $people = DB::table('saved_searches')->whereRaw('exists (select 1 from unnest(places) place where right(place, 4) = any(?::text[]))', ['{'.implode(',', $area->postcodes).'}'])->distinct()->count('user_id');

        return [new Step('buyers', 'Buyers with an alert here', $people, $area->goals['buyers'], 'They hear about a new home the same day.', order: 40)];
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
