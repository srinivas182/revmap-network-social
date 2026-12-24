<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Status;
use Illuminate\Support\Facades\Redis;

final class CacheCheck implements Check
{
    public function name(): string
    {
        return 'Cache and queues store';
    }

    public function run(): CheckResult
    {
        $started = hrtime(true);
        Redis::connection()->command('ping');
        $ms = (int) round((hrtime(true) - $started) / 1e6);

        return new CheckResult($ms > 100 ? Status::Warn : Status::Ok, "Answers in {$ms} ms");
    }
}
