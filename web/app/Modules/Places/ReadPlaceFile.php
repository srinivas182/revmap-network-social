<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Integrations\Contracts\DataFiles;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** The whole file is here: read it. What was there before stays in use until the new addresses are in. */
final class ReadPlaceFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 7200;

    public int $uniqueFor = 7200;

    public function __construct(public readonly int $id)
    {
        $this->onConnection('long')->onQueue('data');
    }

    public function uniqueId(): string
    {
        return (string) $this->id;
    }

    public function handle(DataFiles $files): void
    {
        $one = PlaceFile::query()->where('status', 'reading')->find($this->id);

        if ($one === null) {
            return;
        }

        $folder = storage_path('app/data-'.Str::random(8));
        File::ensureDirectoryExists($folder);

        try {
            if (Artisan::call('places:load', ['file' => AddressFile::open($one->path(), $folder), '--state' => explode(',', $one->states)]) !== 0) {
                throw new RuntimeException(trim(Artisan::output()));
            }

            $words = trim(Artisan::output()).' Loaded '.now('Australia/Melbourne')->format('j F Y').", {$one->states}.";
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
