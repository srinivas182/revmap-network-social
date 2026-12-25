<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use Illuminate\Support\Facades\DB;

final readonly class FeedsRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        return [];
    }

    public function agencies(Area $area, ?array $agencies): array
    {
        return $agencies === null ? [] : DB::table('feed_connections')->where('is_on', true)->whereNotNull('first_received_at')->whereIn('agency_id', $agencies)
            ->selectRaw('agency_id, min(first_received_at) as at')->groupBy('agency_id')->pluck('at', 'agency_id')->map(fn (mixed $at): string => (string) $at)->all();
    }

    public function heading(): string
    {
        return 'CRM sends homes';
    }
}
