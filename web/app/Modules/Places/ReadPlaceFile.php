<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Integrations\Contracts\DataFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** The whole file is here: read it. What was there before stays in use until the new addresses are in. */
final class ReadPlaceFile implements ShouldQueue
{
    use Queueable;

    /** Minutes without a word from the reader. After that it was cut off, such as by a new version of the site. */
    public const QUIET = 6;

    public int $tries = 1;

    public int $timeout = 7200;

    public function __construct(public readonly int $id)
    {
        $this->onConnection('long')->onQueue('data');
    }

    public function handle(DataFiles $files, AddressLoader $loader): void
    {
        $one = PlaceFile::query()->where('status', 'reading')->find($this->id);

        // Another worker is on it, or it is done.
        if ($one === null || ($one->note !== null && $one->updated_at->gt(now()->subMinutes(self::QUIET)))) {
            return;
        }

        $folder = storage_path('app/data-'.Str::random(8));
        File::ensureDirectoryExists($folder);

        try {
            $one->update(['note' => 'Opening the file.']);
            $told = time();
            $words = $loader->load(AddressFile::open($one->path(), $folder), explode(',', $one->states), function (int $total) use ($one, &$told): void {
                if (time() - $told >= 10) {
                    $told = time();
                    $one->update(['note' => number_format($total).' addresses are in.']);
                }
            }).' Loaded '.now('Australia/Melbourne')->format('j F Y').", {$one->states}.";
            Artisan::queue('search:rebuild');
            $one->stop('done', $words);
            $files->given('gnaf', ['states' => $one->states], $words);
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function failed(?Throwable $error): void
    {
        PlaceFile::query()->find($this->id)?->stop('failed', ($error instanceof RuntimeException ? Str::limit($error->getMessage(), 250) : 'We could not read this file. Please send it again.').' What was there before is still in use.');
    }
}
