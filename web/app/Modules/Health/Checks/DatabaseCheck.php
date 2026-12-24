<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Status;
use Illuminate\Support\Facades\DB;

final class DatabaseCheck implements Check
{
    public function name(): string
    {
        return 'Database';
    }

    public function run(): CheckResult
    {
        $started = hrtime(true);
        DB::selectOne('select 1');
        $ms = (int) round((hrtime(true) - $started) / 1e6);

        return new CheckResult($ms > 250 ? Status::Warn : Status::Ok, "Answers in {$ms} ms");
    }
}
