<?php

declare(strict_types=1);

namespace App\Modules\Market;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDOException;
use RuntimeException;
use Throwable;

/** Large files take minutes, so this runs behind the page. */
final class ReadFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public readonly int $id, public readonly string $path)
    {
        $this->onConnection('long')->onQueue('data');
    }

    public function handle(Reader $reader): void
    {
        $file = Load::query()->findOrFail($this->id);

        try {
            // All or nothing, so half a file never counts.
            $done = DB::transaction(fn (): array => $reader->read($file, Storage::disk('local')->path($this->path)));
            $file->update(['status' => 'ready', 'rows' => $done['rows'], 'skipped' => $done['skipped'], 'first_on' => $done['first'], 'last_on' => $done['last']]);
        } finally {
            Storage::disk('local')->delete($this->path);
        }
    }

    public function failed(?Throwable $error): void
    {
        Load::query()->whereKey($this->id)->update(['status' => 'failed', 'problem' => $error instanceof RuntimeException && ! $error instanceof PDOException ? mb_substr($error->getMessage(), 0, 300) : 'This file could not be read. What was there before is still in use.']);
    }
}
