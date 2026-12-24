<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Illuminate\Console\Command;

final class MakeBackupKey extends Command
{
    protected $signature = 'platform:backup-key';

    protected $description = 'Make a new key for encrypting backups';

    public function handle(): int
    {
        $this->line('BACKUP_KEY='.base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen()));
        $this->warn('Keep a copy outside this server. Without it, no backup can be opened.');

        return self::SUCCESS;
    }
}
