<?php

declare(strict_types=1);

namespace App\Modules\Files;

use Generator;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter as Disk;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\StorageAttributes;
use RuntimeException;
use Throwable;

/**
 * Brings files to the store, compares them, and takes them away here or brings them back when HQ asks.
 * It stops after some minutes and goes on at the next start, so a large move never blocks anything.
 */
final class Copier extends Command
{
    /** Only for a moment on the server, and gone after they are used. */
    private const SHORT = ['listing-uploads/', 'reels/', 'market/', 'livewire-tmp/'];

    /** What came in the last days stays here, also after making room. */
    private const KEEP_DAYS = 7;

    protected $signature = 'files:store {--minutes=4 : Stop after this time and go on at the next start}';

    protected $description = 'Copy new files to the store, and do what HQ pressed on its page';

    private int $until = 0;

    public function handle(FarStores $stores): int
    {
        $this->until = now()->addMinutes((int) $this->option('minutes'))->getTimestamp();
        $this->goodbyes($stores);

        foreach (array_keys(FarStores::DISKS) as $name) {
            $state = StoreState::of($name);

            if (! $stores->isOn() && $state->wants !== 'back') {
                continue;
            }

            try {
                $far = $stores->disk($name) ?? throw new RuntimeException('The store is not connected.');
                match ($state->wants) {
                    'back' => $this->back($name, $far, $state), 'free' => $this->round($name, $far, $state, true), 'copy' => $this->round($name, $far, $state, false),
                    default => $state->done_at === null || $state->done_at->lt(now()->subDay()) ? $this->round($name, $far, $state, false) : $this->fresh($name, $far, $state),
                };
            } catch (Throwable $no) {
                report($no);
                // Never the words of the service: an address or a key could stand in them.
                $state->fill(['wrong' => 'The store did not answer. We try again in five minutes. If this stays, press Test.'])->save();
            }
        }

        return self::SUCCESS;
    }

    /** Only what came since last time. Ten minutes twice is better than one file never. */
    private function fresh(string $name, Disk $far, StoreState $state): void
    {
        $start = now();
        $since = $state->looked_at?->subMinutes(10)->getTimestamp() ?? 0;

        foreach ($this->files($this->here($name)) as $one) {
            if ($one->lastModified() < $since || $far->exists($one->path())) {
                continue;
            }

            if ($this->isLate()) {
                return;
            }

            $this->send($name, $far, $one->path());
            $state->files++;
            $state->copied++;
        }

        $state->fill(['looked_at' => $start, 'wrong' => null])->save();
    }

    /** Every file: copied when it is missing or has another size. With $isFree the older ones then leave this server. */
    private function round(string $name, Disk $far, StoreState $state, bool $isFree): void
    {
        $start = now();
        $there = [];

        foreach ($this->files($far->getAdapter()) as $one) {
            $there[$one->path()] = (int) $one['file_size'];
        }

        $here = $this->here($name);
        [$files, $copied, $bytes, $seen] = [0, 0, 0, 0];
        $before = now()->subDays(self::KEEP_DAYS)->getTimestamp();

        foreach ($this->files($here) as $one) {
            $files++;
            $size = (int) $one['file_size'];
            $bytes += $size;
            isset($there[$one->path()]) && $seen++;

            if (($there[$one->path()] ?? null) !== $size) {
                if ($this->isLate()) {
                    continue;
                }

                $this->send($name, $far, $one->path());
                isset($there[$one->path()]) || $seen++;
                $there[$one->path()] = $size;
            }

            $copied++;

            if ($files % 200 === 0) {
                $state->fill(['files' => max($state->files, $files), 'copied' => $copied])->save();
            }

            // Compared once more, byte by byte, just before it leaves.
            if ($isFree && (int) $one->lastModified() < $before && ! $this->isLate() && $this->isSame($here, $far, $one->path())) {
                $here->delete($one->path());
            }
        }

        $left = 0;

        foreach ($this->files($here) as $_) {
            $left++;
        }

        $isDone = $copied === $files && ! $this->isLate();
        $state->fill([
            'files' => count($there) + ($files - $copied), 'copied' => count($there), 'freed' => max(0, count($there) - min($left, count($there))), 'bytes' => array_sum($there), 'looked_at' => $isDone ? $start : $state->looked_at,
            'done_at' => $isDone ? now() : $state->done_at, 'wants' => $isDone ? null : ($state->wants ?? 'copy'), 'wrong' => null,
        ])->save();
    }

    /** Brings back what is only in the store, so the store can be left. Nothing is deleted there. */
    private function back(string $name, Disk $far, StoreState $state): void
    {
        $here = $this->here($name);
        $left = 0;

        foreach ($this->files($far->getAdapter()) as $one) {
            if ($here->fileExists($one->path())) {
                continue;
            }

            if ($this->isLate()) {
                $left++;

                continue;
            }

            // Written beside it first, so a broken line never leaves half a file under the real name.
            $stream = $far->getAdapter()->readStream($one->path());
            $here->writeStream("{$one->path()}.part", $stream, new Config);
            is_resource($stream) && fclose($stream);

            if ($here->fileSize("{$one->path()}.part")->fileSize() !== (int) $one['file_size']) {
                $here->delete("{$one->path()}.part");
                $left++;

                continue;
            }

            $here->move("{$one->path()}.part", $one->path(), new Config);
        }

        $state->fill(['freed' => $left, 'wants' => $left === 0 ? null : 'back', 'wrong' => null])->save();
    }

    private function send(string $name, Disk $far, string $path): void
    {
        $stream = rescue(fn () => $this->here($name)->readStream($path), report: false);

        // Someone deleted it a moment ago.
        if (! is_resource($stream)) {
            return;
        }

        try {
            $far->getAdapter()->writeStream($path, $stream, new Config(['visibility' => 'private']));
        } finally {
            is_resource($stream) && fclose($stream);
        }

        // Deleted while it was on its way: then it must not stay there either.
        $this->here($name)->fileExists($path) || $far->getAdapter()->delete($path);
    }

    private function isSame(FilesystemAdapter $here, Disk $far, string $path): bool
    {
        $sum = function (FilesystemAdapter $disk) use ($path): string {
            $stream = $disk->readStream($path);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            is_resource($stream) && fclose($stream);

            return hash_final($hash);
        };

        return $sum($here) === $sum($far->getAdapter());
    }

    private function goodbyes(FarStores $stores): void
    {
        foreach (Goodbye::query()->orderBy('id')->limit(500)->get() as $one) {
            $done = rescue(function () use ($stores, $one): bool {
                $far = $stores->disk($one->disk)?->getAdapter();
                $far === null || ($one->is_folder ? $far->deleteDirectory($one->path) : $far->delete($one->path));

                return true;
            }, false, false);

            if (! $done) {
                return;
            }

            $one->delete();
        }
    }

    /** The plain folder of this server, without the store behind it. */
    private function here(string $name): FilesystemAdapter
    {
        $disk = Storage::build(['driver' => 'local', 'root' => Storage::disk($name)->path(''), 'throw' => true]);
        assert($disk instanceof Disk);

        return $disk->getAdapter();
    }

    /** @return Generator<int, StorageAttributes> */
    private function files(FilesystemAdapter $disk): Generator
    {
        foreach ($disk->listContents('', true) as $one) {
            if ($one->isFile() && ! str_starts_with(basename($one->path()), '.') && ! str_ends_with($one->path(), '.part') && ! array_any(self::SHORT, fn (string $folder): bool => str_starts_with($one->path(), $folder))) {
                yield $one;
            }
        }
    }

    private function isLate(): bool
    {
        return now()->getTimestamp() >= $this->until;
    }
}
