<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Started from Admin: makes a backup, then proves it. */
final class BackUpNow implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 7200;

    public int $tries = 1;

    public int $uniqueFor = 7200;

    public function handle(Backups $backups): void
    {
        $backup = $backups->run();

        if ($backup->status === 'done') {
            $backups->verify($backup);
        }
    }
}
