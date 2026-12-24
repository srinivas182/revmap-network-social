<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class HealthController
{
    public function index(HealthReport $report): Response
    {
        $last = HealthSample::query()->latest('id')->first();

        return Inertia::render('health/index', [
            'last' => $last === null ? null : [
                'status' => $last->status->value,
                'checks' => $last->checks,
                'at' => $last->created_at->toIso8601String(),
            ],
            'uptime' => $report->uptime(30),
            'days' => $report->days(30),
            'traffic' => $report->traffic(),
        ]);
    }

    public function check(HealthMonitor $monitor): RedirectResponse
    {
        $monitor->sample();

        return back()->with('message', 'Checked just now.');
    }
}
