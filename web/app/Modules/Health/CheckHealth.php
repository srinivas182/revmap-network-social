<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Illuminate\Console\Command;

final class CheckHealth extends Command
{
    protected $signature = 'platform:check-health';

    protected $description = 'Check every part of the platform and save the result';

    public function handle(HealthMonitor $monitor): int
    {
        $sample = $monitor->sample();
        $this->table(['Part', 'Status', 'Message'], $sample->checks);

        HealthSample::query()->where('created_at', '<', now()->subDays(90))->delete();

        return $sample->status === Status::Down ? self::FAILURE : self::SUCCESS;
    }
}
