<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class PeopleRegion implements ProvidesRegion
{
    public function steps(Area $area): array
    {
        $ids = array_keys($this->agencies($area, null));

        return [
            new Step('agencies', 'Agencies that joined', DB::table('memberships')->where(['role' => 'agency', 'status' => 'active'])->whereIn('agency_id', $ids)->distinct()->count('agency_id'), $area->goals['agencies'], 'Approved, with an office or a home here.', '/admin/people', true, 20),
            new Step('agents', 'Agents with a photo', DB::table('memberships')->join('agent_profiles', 'agent_profiles.user_id', '=', 'memberships.user_id')->where('status', 'active')->whereIn('agency_id', $ids)->whereNotNull('photo')->distinct()->count('memberships.user_id'), $area->goals['agencies'], 'A face brings more questions than a name.', '/admin/people', order: 24),
        ];
    }

    public function agencies(Area $area, ?array $agencies): array
    {
        // An agency without homes yet belongs here when its office does.
        $here = '\\m('.implode('|', $area->postcodes).')\\M';

        return DB::table('agencies')->when($agencies !== null, fn (Builder $query) => $query->whereIn('id', $agencies ?? []))
            ->when($agencies === null, fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->whereIn('id', DB::table('offices')->select('agency_id')->whereRaw('address ~ ?', [$here]))
                ->orWhereIn('id', DB::table('agency_profiles')->select('agency_id')->whereRaw('address ~ ?', [$here]))))
            ->pluck('created_at', 'id')->map(fn (mixed $at): string => (string) $at)->all();
    }

    public function heading(): string
    {
        return 'Joined';
    }
}
