<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Modules\Backups\Contracts\BackupHistory;
use App\Platform\Settings\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class Backups implements BackupHistory
{
    public function __construct(
        private readonly Database $database,
        private readonly Settings $settings,
    ) {}

    public function run(): Backup
    {
        /** @var list<string> $disks */
        $disks = config('backups.disks');
        $backup = Backup::query()->create(['status' => 'running', 'disks' => $disks]);
        $folder = $this->folder();

        try {
            $counts = $this->database->dump("{$folder}/plain");
            $this->convert("{$folder}/plain", "{$folder}/sealed", $this->cipher()->encrypt(...));
            File::delete("{$folder}/plain");

            $checksum = (string) hash_file('sha256', "{$folder}/sealed");

            foreach ($disks as $disk) {
                $stream = $this->open("{$folder}/sealed", 'rb');

                try {
                    if (! Storage::disk($disk)->writeStream($backup->file(), $stream)) {
                        throw new RuntimeException("Could not save to {$disk}.");
                    }
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }

            $backup->update([
                'status' => 'done', 'size' => File::size("{$folder}/sealed"), 'checksum' => $checksum,
                'row_counts' => $counts, 'finished_at' => now(),
            ]);
            $this->deleteOld();
        } catch (Throwable $error) {
            report($error);
            $backup->update(['status' => 'failed', 'error' => mb_substr($error->getMessage(), 0, 300), 'finished_at' => now()]);
        } finally {
            File::deleteDirectory($folder);
        }

        return $backup;
    }

    /** Fetches the last copy, opens it, restores it aside and compares every table. */
    public function verify(Backup $backup): Backup
    {
        $folder = $this->folder();
        $started = hrtime(true);

        try {
            // The last disk is the second provider, so the far copy is the one we prove.
            $source = Storage::disk(collect($backup->disks)->last() ?? 'backups')->readStream($backup->file())
                ?? throw new RuntimeException('The backup file is missing.');
            $target = $this->open("{$folder}/sealed", 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);

            if (! hash_equals((string) $backup->checksum, (string) hash_file('sha256', "{$folder}/sealed"))) {
                throw new RuntimeException('The backup file has changed since it was made.');
            }

            $this->convert("{$folder}/sealed", "{$folder}/plain", $this->cipher()->decrypt(...));

            $this->database->restoreAside("{$folder}/plain", function (array $counts) use ($backup): void {
                $expected = $backup->row_counts ?? [];
                ksort($expected);
                ksort($counts);

                if ($counts !== $expected) {
                    throw new RuntimeException('The restored database does not match the original.');
                }
            });

            $rows = array_sum($backup->row_counts ?? []);
            $tables = count($backup->row_counts ?? []);
            $result = [true, "Restored {$tables} tables and ".number_format($rows).' rows. All match.'];
        } catch (Throwable $error) {
            report($error);
            $result = [false, mb_substr($error->getMessage(), 0, 300)];
        } finally {
            File::deleteDirectory($folder);
        }

        $backup->update([
            'verify_ok' => $result[0], 'verify_message' => $result[1],
            'verify_seconds' => (int) ceil((hrtime(true) - $started) / 1e9), 'verified_at' => now(),
        ]);

        return $backup;
    }

    public function lastGood(): ?Backup
    {
        return Backup::query()->where('status', 'done')->latest('created_at')->first();
    }

    public function lastGoodAt(): ?CarbonInterface
    {
        return $this->lastGood()?->created_at;
    }

    private function deleteOld(): void
    {
        $keep = $this->lastGood()?->id;

        Backup::query()
            ->where('created_at', '<', now()->subDays((int) $this->settings->get('backups.keep-days')))
            ->whereKeyNot($keep)
            ->each(function (Backup $old): void {
                foreach ($old->disks as $disk) {
                    Storage::disk($disk)->delete($old->file());
                }

                $old->delete();
            });
    }

    private function cipher(): Cipher
    {
        return new Cipher(config('backups.key'));
    }

    /** @param callable(resource, resource): void $convert */
    private function convert(string $from, string $to, callable $convert): void
    {
        $in = $this->open($from, 'rb');
        $out = $this->open($to, 'wb');

        try {
            $convert($in, $out);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** @return resource */
    private function open(string $path, string $mode)
    {
        return fopen($path, $mode) ?: throw new RuntimeException('Could not open a working file.');
    }

    private function folder(): string
    {
        $folder = storage_path('app/backup-work/'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($folder, 0700);

        return $folder;
    }
}
