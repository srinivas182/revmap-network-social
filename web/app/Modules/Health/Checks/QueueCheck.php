<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Heartbeat;
use App\Modules\Health\Status;
use Illuminate\Support\Facades\Queue;

/** Work that piles up is the first sign that a worker stopped or the site has grown out of its server. */
final class QueueCheck implements Check
{
    /** The most that may wait. A sign-in code waits behind the first one, so that is the smallest. */
    private const MOST = ['default' => 300, 'search' => 2_000, 'events' => 50_000, 'feeds' => 3_000, 'photos' => 30_000];

    public function name(): string
    {
        return 'Work in line';
    }

    public function run(): CheckResult
    {
        foreach (Heartbeat::OTHERS as $queue => $name) {
            $beat = Heartbeat::age(Heartbeat::WORKER.'.'.$queue, $name);

            if ($beat->status !== Status::Ok) {
                return new CheckResult($beat->status, str_contains($beat->message, $name) ? $beat->message : "{$name}: {$beat->message}");
            }
        }

        $waiting = [];

        foreach (array_keys(self::MOST) as $queue) {
            $waiting[$queue] = Queue::size($queue);
        }

        $long = array_filter($waiting, fn (int $size, string $queue): bool => $size > self::MOST[$queue], ARRAY_FILTER_USE_BOTH);

        if ($long !== []) {
            return new CheckResult(Status::Warn, implode(', ', array_map(fn (string $queue, int $size): string => number_format($size).' waiting in '.$queue, array_keys($long), $long)));
        }

        return new CheckResult(Status::Ok, array_sum($waiting) === 0 ? 'Nothing waits' : number_format(array_sum($waiting)).' waiting, which is normal');
    }
}
