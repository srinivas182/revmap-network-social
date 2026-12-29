<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PeopleOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $days = DB::table('users')->where('is_group', false)->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $trend = array_map(fn (int $ago): int => (int) ($days[now()->subDays($ago)->toDateString()] ?? 0), range(13, 0));
        $week = array_sum(array_slice($trend, -7));

        return [new Kpi('People', number_format(DB::table('users')->where('is_group', false)->whereNotLike('email', '%@closed.invalid')->count()), "{$week} joined in 7 days", $week > 0 ? 'good' : 'plain', '/admin/people', $trend, 5)];
    }

    public function tasks(): array
    {
        $waiting = Check::query()->where('status', 'waiting')->selectRaw('count(*) as total, min(created_at) as oldest')->toBase()->firstOrFail();
        $total = (int) $waiting->total;

        if ($total === 0) {
            return [];
        }

        $late = CarbonImmutable::parse($waiting->oldest)->lt(now()->subDay());

        return [new Task("{$total} ".Str::plural('person', $total).' waiting for approval', 'The oldest came '.CarbonImmutable::parse($waiting->oldest)->diffForHumans().'.', 'Check', '/admin/approvals', $late ? 'warn' : 'plain', $late ? 2 : 4)];
    }
}
