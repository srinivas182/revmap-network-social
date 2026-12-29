<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;

final class WorkflowsOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $week = Run::query()->where('created_at', '>=', now()->subWeek())->toBase()->selectRaw("count(*) as total, coalesce(sum(saved), 0) as saved, count(*) filter (where status = 'failed') as failed")->first();
        $failed = (int) ($week->failed ?? 0);

        $hours = max(0, (int) round(((int) ($week->saved ?? 0)) / 60));

        return [new Kpi('Workflow runs in 7 days', number_format((int) ($week->total ?? 0)), $failed > 0 ? "{$failed} failed" : "About {$hours} ".($hours === 1 ? 'hour' : 'hours').' saved', $failed > 0 ? 'bad' : 'plain', order: 74)];
    }

    public function tasks(): array
    {
        return [];
    }
}
