<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Modules\Backups\Contracts\BackupHistory;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;

final class BackupsModule extends Module
{
    public function key(): string
    {
        return 'backups';
    }

    public function name(): string
    {
        return 'Backups';
    }

    public function description(): string
    {
        return 'Encrypts a copy of the database every few minutes and proves it can be restored.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Backups', '/admin/backups', 'backup', 50, StaffArea::Backups)];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('backups.every', 'Make a backup every (minutes)', 'This is the most work that can be lost. A backup never takes more than a tenth of the time, so a big database makes fewer.', 'integer', 10, ['min:10', 'max:1440']),
            new SettingDefinition('backups.keep-days', 'Keep backups for (days)', 'Every backup of the last day is kept, then one for each day. The newest always stays.', 'integer', 30, ['min:7', 'max:365']),
        ];
    }

    public function commands(): array
    {
        return [RunBackup::class, VerifyBackup::class, RestoreBackup::class, CopyFiles::class, MakeBackupKey::class];
    }

    public function bindings(): array
    {
        return [BackupHistory::class => Backups::class];
    }

    public function overview(): string
    {
        return BackupsOverview::class;
    }

    public function launch(): string
    {
        return BackupsGates::class;
    }
}
