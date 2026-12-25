<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use Illuminate\Support\Facades\DB;

final readonly class LeadsRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        return [];
    }

    public function agencies(Area $area, ?array $agencies): array
    {
        if ($agencies === null) {
            return [];
        }

        // Each agency has its own board of leads.
        $boards = array_combine(array_map(Board::ofAgency(...), $agencies), $agencies);
        $days = [];

        foreach (DB::table('leads')->whereIn('board', array_keys($boards))->selectRaw('board, min(created_at) as at')->groupBy('board')->pluck('at', 'board') as $board => $at) {
            $days[$boards[$board]] = (string) $at;
        }

        return $days;
    }

    public function heading(): string
    {
        return 'First lead';
    }
}
