<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;

/** Numbers for SRE. Who the people are stays with the agent or the business. */
final class LeadsOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $days = Lead::query()->toBase()->where('created_at', '>=', today()->subDays(13))->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $trend = array_map(fn (int $ago): int => (int) ($days[today()->subDays($ago)->toDateString()] ?? 0), range(13, 0));
        $late = Lead::query()->unanswered()->where('created_at', '<', now()->subDay())->count();

        return array_sum($trend) + $late === 0 ? [] : [new Kpi('Leads', number_format(array_sum(array_slice($trend, 7))), $late === 0 ? 'Last 7 days' : "{$late} wait over a day", $late === 0 ? 'good' : 'warn', null, $trend, 30)];
    }

    public function tasks(): array
    {
        return [];
    }
}
