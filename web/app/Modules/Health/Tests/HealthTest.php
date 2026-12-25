<?php

declare(strict_types=1);

use App\Modules\Health\HealthAlert;
use App\Modules\Health\HealthMonitor;
use App\Modules\Health\HealthReport;
use App\Modules\Health\HealthSample;
use App\Modules\Health\Heartbeat;
use App\Modules\Health\RequestMetrics;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('counts requests, errors and speed', function (): void {
    $this->travelTo('2026-12-24 01:02:00');
    $metrics = app(RequestMetrics::class);

    foreach (range(1, 19) as $ignored) {
        $metrics->record(40, false);
    }
    $metrics->record(900, true);

    $this->travelTo('2026-12-24 01:06:00');
    $metrics->collect();
    $metrics->collect();

    expect((int) DB::table('request_metrics')->sum('requests'))->toBe(20);
    $traffic = app(HealthReport::class)->traffic();
    expect($traffic['errors'])->toBe(1)->and($traffic['errorRate'])->toBe(5.0)->and(end($traffic['hours'])['p95'])->toBe(50);
});

it('finds the time that 95 of 100 requests stay under', function (): void {
    $metrics = app(RequestMetrics::class);

    expect($metrics->percentile([]))->toBeNull()
        ->and($metrics->percentile([['100' => 90, '500' => 10]]))->toBe(500)
        ->and($metrics->percentile([['100' => 96, '500' => 4]]))->toBe(100)
        ->and($metrics->percentile([['0' => 1]]))->toBe(10000);
});

it('warns once when a part stays down, and once when it works again', function (): void {
    Mail::fake();
    app(Settings::class)->set('health.alert-email', 'team@example.test', 'Test');
    $monitor = app(HealthMonitor::class);
    $running = function (): void {
        Heartbeat::beat(Heartbeat::SCHEDULER);
        Heartbeat::beat(Heartbeat::WORKER);
        array_map(fn (string $queue) => Heartbeat::beat(Heartbeat::WORKER.'.'.$queue), array_keys(Heartbeat::OTHERS));
    };

    $monitor->sample(); // no heartbeat yet: down
    Mail::assertNothingSent();
    $monitor->sample();
    $monitor->sample();
    Mail::assertSent(HealthAlert::class, 1);

    $running();
    $monitor->sample();
    $monitor->sample();
    Mail::assertSent(HealthAlert::class, 2);
    Mail::assertSent(HealthAlert::class, fn (HealthAlert $mail): bool => $mail->recovered);
});

it('works out time online from the checks', function (): void {
    expect(app(HealthReport::class)->uptime(30))->toBeNull();

    foreach (['ok', 'ok', 'warn', 'down'] as $status) {
        HealthSample::query()->create(['status' => $status, 'checks' => []]);
    }

    expect(app(HealthReport::class)->uptime(30))->toBe(75.0);
    expect(app(HealthReport::class)->days(2)[1]['status'])->toBe('down');
});
