<?php

declare(strict_types=1);

namespace App\Modules\Backups\Contracts;

use Carbon\CarbonInterface;

interface BackupHistory
{
    public function lastGoodAt(): ?CarbonInterface;

    /** Three times as long ago as it should be. */
    public function isLate(): bool;
}
