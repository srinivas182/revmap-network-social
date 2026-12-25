<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Illuminate\Support\Facades\DB;

final readonly class MarketRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        return [new Step('sales', 'Sold prices loaded', DB::table('market_sales')->whereIn('postcode', $area->postcodes)->whereNull('hidden_at')->count(), 100, 'Suburb pages and price ranges need sales of the last year.', '/admin/market', order: 16)];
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
