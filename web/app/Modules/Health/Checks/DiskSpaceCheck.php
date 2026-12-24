<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Status;

final class DiskSpaceCheck implements Check
{
    public function name(): string
    {
        return 'Server space';
    }

    public function run(): CheckResult
    {
        $free = (int) floor(disk_free_space(storage_path()) / max(1, (float) disk_total_space(storage_path())) * 100);

        return new CheckResult(
            match (true) {
                $free < 5 => Status::Down,
                $free < 15 => Status::Warn,
                default => Status::Ok,
            },
            "{$free}% free",
        );
    }
}
