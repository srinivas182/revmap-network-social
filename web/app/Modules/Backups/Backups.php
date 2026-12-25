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

    /**
     * For a new server after a disaster. It needs only the backup files and the two keys: this database knows no backups yet.
     *
     * @return array{file: string, rows: array<string, int>}
     */
    public function restore(string $disk, ?string $file = null): array
    {
        $this->database->isEmpty() || throw new RuntimeException('This database is not empty. A restore only goes into a new, empty one.');
        // The names start with the time they were made, so the last name is the newest.
        $all = Storage::disk($disk)->files('database');
        sort($all);
        $file ??= array_last($all) ?? throw new RuntimeException("There is no backup on {$disk}.");
        $folder = $this->folder();

        try {
            $source = Storage::disk($disk)->readStream($file) ?? throw new RuntimeException("{$file} is not on {$disk}.");
            $target = $this->open("{$folder}/sealed", 'wb');
            stream_copy_to_stream($source, $target);
            fclose($target);
            $this->convert("{$folder}/sealed", "{$folder}/plain", $this->cipher()->decrypt(...));
            File::delete("{$folder}/sealed");
            $rows = $this->database->restoreHere("{$folder}/plain");
            // This backup was still running when it copied itself. It is done, as we have just seen.
            Backup::query()->where('status', 'running')->update(['status' => 'failed', 'error' => 'This was the copy that the platform was restored from.', 'finished_at' => now()]);

            return ['file' => $file, 'rows' => $rows];
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /** Often while it is quick, and never more than a tenth of the time. */
    public function isDue(): bool
    {
        $last = Backup::query()->latest('created_at')->first();

        if ($last === null) {
            return true;
        }

        $took = $last->finished_at === null ? 0 : (int) $last->created_at->diffInSeconds($last->finished_at);

        // One that is still running after four hours was cut off, by a restart for example.
        if ($last->status === 'running' && $last->created_at->gt(now()->subHours(4))) {
            return false;
        }

        return $last->created_at->addSeconds(max($this->every() * 60, $took * 10))->lte(now()->addSeconds(20));
    }

    public function isLate(): bool
    {
        $last = $this->lastGood();

        if ($last === null) {
            return true;
        }

        $took = $last->finished_at === null ? 0 : (int) $last->created_at->diffInSeconds($last->finished_at);

        return $last->created_at->addSeconds(3 * max($this->every() * 60, $took * 10, 3600))->isPast();
    }

    /** Minutes between two backups. */
    public function every(): int
    {
        return (int) $this->settings->get('backups.every');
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
        // All of the last day, then the first of each day.
        $older = Backup::query()->where('created_at', '<', now()->subDay())->where('created_at', '>=', now()->subDays((int) $this->settings->get('backups.keep-days')));
        $first = (clone $older)->where('status', 'done')->selectRaw('min(id) as id')->groupByRaw("date_trunc('day', created_at)")->pluck('id');
        (clone $older)->whereKeyNot($first->push($keep)->filter()->all())->each($this->forget(...));

        Backup::query()
            ->where('created_at', '<', now()->subDays((int) $this->settings->get('backups.keep-days')))
            ->whereKeyNot($keep)
            ->each($this->forget(...));
    }

    private function forget(Backup $old): void
    {
        foreach ($old->disks as $disk) {
            Storage::disk($disk)->delete($old->file());
        }

        $old->delete();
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
