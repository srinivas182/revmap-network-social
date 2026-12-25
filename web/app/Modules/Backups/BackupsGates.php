<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;

final readonly class BackupsGates implements ProvidesGates
{
    public function __construct(private Backups $backups) {}

    public function gates(): array
    {
        $last = $this->backups->lastGood();

        return [
            new Gate('backup', 'A backup was made and opened again', $last?->verify_ok === true, 'We open it in an empty database and count the rows.', 'MCS', '/admin/backups', order: 30),
            new Gate('backup-second', 'Backups are at a second company', count((array) config('backups.disks')) > 1, 'So one company cannot lose everything.', 'MCS', '/admin/backups', order: 31),
        ];
    }
}
