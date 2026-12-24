<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Runs every minute. If its marks get old, timed jobs or workers have stopped. */
final class Heartbeat extends Command
{
    public const SCHEDULER = 'heartbeat.scheduler';

    public const WORKER = 'heartbeat.worker';

    protected $signature = 'platform:heartbeat';

    protected $description = 'Prove that timed jobs and background workers are running';

    public function handle(RequestMetrics $metrics): int
    {
        self::beat(self::SCHEDULER);
        dispatch(static fn () => self::beat(self::WORKER));
        $metrics->collect();

        return self::SUCCESS;
    }

    public static function beat(string $key): void
    {
        Cache::put($key, now()->getTimestamp(), now()->addDay());
    }

    public static function age(string $key, string $label): CheckResult
    {
        $last = Cache::get($key);

        if ($last === null) {
            return new CheckResult(Status::Down, "{$label} not seen in the last day");
        }

        $minutes = intdiv(now()->getTimestamp() - (int) $last, 60);

        return match (true) {
            $minutes >= 10 => new CheckResult(Status::Down, "Stopped {$minutes} minutes ago"),
            $minutes >= 3 => new CheckResult(Status::Warn, "Late by {$minutes} minutes"),
            default => new CheckResult(Status::Ok, 'Running'),
        };
    }
}
