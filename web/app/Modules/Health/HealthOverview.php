<?php

declare(strict_types=1);

namespace App\Modules\Health;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Str;

final class HealthOverview implements ProvidesOverview
{
    public function __construct(private readonly HealthReport $report) {}

    public function kpis(): array
    {
        $traffic = $this->report->traffic();
        $uptime = $this->report->uptime(30);
        $last = HealthSample::query()->latest('id')->first();
        $working = $last === null ? 0 : count(array_filter($last->checks, fn (array $check): bool => $check['status'] === 'ok'));

        return [
            new Kpi(
                'Parts working',
                $last === null ? 'Not checked' : $working.' of '.count($last->checks),
                $last === null ? 'First check runs in 5 minutes' : 'Checked '.$last->created_at->diffForHumans(),
                match ($last?->status) {
                    Status::Ok => 'good', Status::Warn => 'warn', Status::Down => 'bad', null => 'plain'
                },
                '/admin/health', order: 10,
            ),
            new Kpi(
                'Time online', $uptime === null ? 'No data yet' : $uptime.'%', 'Last 30 days, target 99.9%',
                $uptime === null ? 'plain' : ($uptime >= 99.9 ? 'good' : 'warn'), '/admin/health', order: 20,
            ),
            new Kpi(
                'Requests in 24 hours', number_format($traffic['requests']),
                $traffic['errors'] === 0 ? 'No errors' : $traffic['errors'].' '.Str::plural('error', $traffic['errors']),
                match (true) {
                    $traffic['errors'] === 0 => 'good', $traffic['errorRate'] >= 1 => 'bad', default => 'warn'
                }, '/admin/health',
                array_column($traffic['hours'], 'requests'), 30,
            ),
        ];
    }

    public function tasks(): array
    {
        $tasks = [];

        foreach (HealthSample::query()->latest('id')->first()->checks ?? [] as $check) {
            if ($check['status'] !== 'ok') {
                $down = $check['status'] === 'down';
                $tasks[] = new Task($check['name'], $check['message'], 'Look', '/admin/health', $down ? 'bad' : 'warn', $down ? 1 : 3);
            }
        }

        return $tasks;
    }
}
