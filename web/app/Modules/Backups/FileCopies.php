<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\StorageAttributes;
use LimitIterator;
use RuntimeException;

/**
 * Photos and private files, kept a second time with another provider.
 * Private files are already encrypted with APP_KEY before they are saved, so the copy cannot be read either.
 */
final readonly class FileCopies
{
    private const FROM = ['media', 'local'];

    public function __construct(private Settings $settings) {}

    public function isOn(): bool
    {
        return filled(config('backups.files'));
    }

    public function lastAt(): ?CarbonImmutable
    {
        $at = Cache::get('backups:files');

        return is_int($at) ? CarbonImmutable::createFromTimestamp($at) : null;
    }

    /** Copies what is new since last time. A full round also looks at every older file. */
    public function send(bool $full = false): int
    {
        $start = now()->timestamp;
        // Ten minutes twice is better than one file never.
        $since = $full ? 0 : ($this->lastAt()?->subMinutes(10)->timestamp ?? 0);
        $sent = 0;

        foreach (self::FROM as $name) {
            $from = Storage::disk($name);

            foreach ($this->each($from) as $file) {
                if ($file->lastModified() >= $since && ! $this->far()->exists("files/{$name}/{$file->path()}")) {
                    $this->copy($from, $file->path(), $this->far(), "files/{$name}/{$file->path()}") && $sent++;
                }
            }
        }

        Cache::forever('backups:files', $start);

        return $sent;
    }

    /** After a disaster: brings every missing file back to this server. */
    public function bringBack(): int
    {
        $brought = 0;

        foreach (self::FROM as $name) {
            foreach ($this->each($this->far(), "files/{$name}") as $file) {
                $path = substr($file->path(), strlen("files/{$name}/"));
                Storage::disk($name)->exists($path) || ($this->copy($this->far(), $file->path(), Storage::disk($name), $path) && $brought++);
            }
        }

        return $brought;
    }

    /** What was deleted here is deleted there too, after as many days as a backup lives. A person who left must be gone everywhere. */
    public function tidy(): int
    {
        $before = now()->subDays((int) $this->settings->get('backups.keep-days'))->timestamp;
        $gone = 0;

        foreach (self::FROM as $name) {
            // An empty disk is a new server or a wrong folder. Then nothing may be deleted.
            if (iterator_count(new LimitIterator($this->each(Storage::disk($name)), 0, 1)) === 0) {
                continue;
            }

            foreach ($this->each($this->far(), "files/{$name}") as $file) {
                if ($file->lastModified() < $before && ! Storage::disk($name)->exists(substr($file->path(), strlen("files/{$name}/")))) {
                    $this->far()->delete($file->path()) && $gone++;
                }
            }
        }

        return $gone;
    }

    private function far(): FilesystemAdapter
    {
        $disk = config('backups.files');

        return Storage::disk(is_string($disk) && $disk !== '' ? $disk : throw new RuntimeException('BACKUP_FILES_DISK is not set.'));
    }

    /** @return Generator<int, StorageAttributes> */
    private function each(FilesystemAdapter $disk, string $folder = ''): Generator
    {
        foreach ($disk->getDriver()->listContents($folder, true) as $one) {
            if ($one->isFile() && ! str_starts_with(basename($one->path()), '.')) {
                yield $one;
            }
        }
    }

    private function copy(FilesystemAdapter $from, string $path, FilesystemAdapter $to, string $new): bool
    {
        $stream = $from->readStream($path);

        // Someone deleted it a moment ago.
        if ($stream === null) {
            return false;
        }

        try {
            return $to->writeStream($new, $stream);
        } finally {
            is_resource($stream) && fclose($stream);
        }
    }
}
