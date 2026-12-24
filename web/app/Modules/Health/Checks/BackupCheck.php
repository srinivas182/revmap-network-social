<?php

declare(strict_types=1);

namespace App\Modules\Health\Checks;

use App\Modules\Backups\Contracts\BackupHistory;
use App\Modules\Health\Check;
use App\Modules\Health\CheckResult;
use App\Modules\Health\Status;

final class BackupCheck implements Check
{
    public function __construct(private readonly BackupHistory $backups) {}

    public function name(): string
    {
        return 'Backups';
    }

    public function run(): CheckResult
    {
        $last = $this->backups->lastGoodAt();

        if ($last === null) {
            return new CheckResult(Status::Warn, 'No backup yet');
        }

        return new CheckResult($last->lt(now()->subHours(26)) ? Status::Warn : Status::Ok, 'Last one '.$last->diffForHumans());
    }
}
