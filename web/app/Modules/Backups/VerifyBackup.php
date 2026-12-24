<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Illuminate\Console\Command;

final class VerifyBackup extends Command
{
    protected $signature = 'platform:verify-backup {id? : The newest one when left out}';

    protected $description = 'Restore a backup into a separate database and compare it';

    public function handle(Backups $backups): int
    {
        $id = $this->argument('id');
        $backup = $id === null ? $backups->lastGood() : Backup::query()->where('status', 'done')->find($id);

        if ($backup === null) {
            $this->error('There is no finished backup to check.');

            return self::FAILURE;
        }

        $backups->verify($backup);
        $backup->verify_ok ? $this->info((string) $backup->verify_message) : $this->error((string) $backup->verify_message);

        return $backup->verify_ok ? self::SUCCESS : self::FAILURE;
    }
}
