<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Illuminate\Console\Command;

final class RunBackup extends Command
{
    protected $signature = 'platform:backup';

    protected $description = 'Make an encrypted copy of the database';

    public function handle(Backups $backups): int
    {
        $backup = $backups->run();

        if ($backup->status !== 'done') {
            $this->error((string) $backup->error);

            return self::FAILURE;
        }

        $this->info("Backup {$backup->id} is ready (".number_format((int) $backup->size).' bytes).');

        return self::SUCCESS;
    }
}
