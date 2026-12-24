<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Heartbeat;
use App\Modules\Health\Status;
use Illuminate\Support\Facades\Queue;

final class WorkerCheck implements Check
{
    public function name(): string
    {
        return 'Background work';
    }

    public function run(): CheckResult
    {
        $beat = Heartbeat::age(Heartbeat::WORKER, 'Background work');
        $waiting = Queue::size();

        if ($beat->status !== Status::Ok) {
            return new CheckResult($beat->status, $beat->message.". {$waiting} jobs waiting");
        }

        return new CheckResult($waiting > 1000 ? Status::Warn : Status::Ok, "{$waiting} jobs waiting");
    }
}
