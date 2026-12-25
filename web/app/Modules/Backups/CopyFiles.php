<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Illuminate\Console\Command;

final class CopyFiles extends Command
{
    protected $signature = 'platform:copy-files {--full : Look at every file, and tidy up what was deleted here} {--back : Bring files back after a disaster}';

    protected $description = 'Keep photos and private files a second time with another provider';

    public function handle(FileCopies $copies): int
    {
        if (! $copies->isOn()) {
            $this->warn('Files are kept in one place only. Set BACKUP_FILES_DISK to keep a second copy.');

            return self::SUCCESS;
        }

        if ($this->option('back')) {
            $this->info(number_format($copies->bringBack()).' files came back.');

            return self::SUCCESS;
        }

        $this->info(number_format($copies->send((bool) $this->option('full'))).' files copied.');
        $this->option('full') && $this->info(number_format($copies->tidy()).' old copies deleted.');

        return self::SUCCESS;
    }
}
