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
        $bytes = (float) disk_free_space(storage_path());
        $free = (int) floor($bytes / max(1, (float) disk_total_space(storage_path())) * 100);

        return new CheckResult(
            match (true) {
                $free < 5 => Status::Down,
                $free < 15 => Status::Warn,
                default => Status::Ok,
            },
            "{$free}% free, ".number_format($bytes / 1024 ** 3).' GB',
        );
    }
}
