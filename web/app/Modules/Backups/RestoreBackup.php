<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

/** The first step on a new server after a disaster. See docs/recovery.md. */
final class RestoreBackup extends Command
{
    protected $signature = 'platform:restore {file? : Such as database/01abc.sre-backup. The newest one when left out} {--disk= : backups or backups-offsite. The last one in BACKUP_DISKS when left out} {--place=Test computer : Where this runs} {--out= : Write the result to this file, for platform:trial-save}';

    protected $description = 'Bring the whole database back from a backup into a new, empty database';

    public function handle(Backups $backups): int
    {
        /** @var list<string> $disks */
        $disks = config('backups.disks');
        $start = microtime(true);

        try {
            $done = $backups->restore($this->option('disk') ?? (string) array_last($disks), $this->argument('file'));
        } catch (RuntimeException $problem) {
            $this->error($problem->getMessage());

            return self::FAILURE;
        }

        $seconds = round(microtime(true) - $start, 1);
        $out = $this->option('out');
        $out === null || File::put($out, json_encode(['kind' => 'restore', 'place' => $this->option('place'), 'homes' => $done['rows']['search_homes'] ?? null, 'people' => null, 'done_at' => now()->toIso8601String(), 'results' => [
            ['name' => 'Whole database back in an empty one', 'first' => $seconds, 'usual' => $seconds, 'target' => 4 * 3600, 'unit' => 's', 'note' => number_format(array_sum($done['rows'])).' rows in '.count($done['rows']).' tables, from the encrypted file'],
        ]], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        $this->info('Restored '.number_format(array_sum($done['rows'])).' rows in '.count($done['rows'])." tables from {$done['file']} in {$seconds} seconds.");
        $this->line('Next: php artisan platform:copy-files --back');

        return self::SUCCESS;
    }
}
