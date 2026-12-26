<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Does the steps of one run, up to the next wait. */
final class DoRun implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(private readonly int $run) {}

    public function handle(Runner $runner): void
    {
        Cache::lock("workflow-run.{$this->run}", 120)->get(fn () => $runner->go($this->run));
    }

    public function failed(): void
    {
        $run = Run::query()->find($this->run);

        if ($run !== null && $run->finished_at === null) {
            $run->note('This step did not work. We told SRE.', false);
            $run->update(['status' => 'failed', 'finished_at' => now()]);
        }
    }
}
