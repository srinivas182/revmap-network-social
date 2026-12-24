<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Heartbeat;

final class SchedulerCheck implements Check
{
    public function name(): string
    {
        return 'Timed jobs';
    }

    public function run(): CheckResult
    {
        return Heartbeat::age(Heartbeat::SCHEDULER, 'Timed jobs');
    }
}
