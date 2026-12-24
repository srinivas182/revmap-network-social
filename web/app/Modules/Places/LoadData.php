<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\ServiceNotes;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Downloads one official data file and loads it. What was there before stays until the new file has been read. */
final class LoadData implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const MOST_BYTES = 6 * 1024 ** 3;

    public int $tries = 1;

    public int $timeout = 7200;

    public int $uniqueFor = 7200;

    public function __construct(public readonly string $service)
    {
        $this->onConnection('long')->onQueue('data');
    }

    public function uniqueId(): string
    {
        return $this->service;
    }

    public function handle(Credentials $credentials, ServiceNotes $notes, SchoolZones $zones): void
    {
        $keys = $credentials->for($this->service);

        if ($keys === null) {
            return;
        }

        $folder = storage_path('app/data-'.Str::random(8));
        File::ensureDirectoryExists($folder);

        try {
            $file = $this->download($keys['address'], $folder);
            $notes->write($this->service, $this->service === 'gnaf' ? $this->addresses($file, $folder, $keys['states']) : $this->schools($file, $zones, (int) $keys['year']));
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function failed(?Throwable $error): void
    {
        app(ServiceNotes::class)->write($this->service, 'It did not load. '.($error instanceof RuntimeException ? Str::limit($error->getMessage(), 200) : 'Please check the address and try again.').' What was there before is still in use.');
    }

    private function download(string $address, string $folder): string
    {
        $file = "{$folder}/data";
        Http::timeout(3600)->connectTimeout(10)->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])->sink($file)
            ->withOptions(['progress' => fn (int $total, int $now) => max($total, $now) > self::MOST_BYTES ? throw new RuntimeException('This file is larger than 6 GB.') : null])->get($address)->throw();

        return $file;
    }

    private function addresses(string $file, string $folder, string $states): string
    {
        $zip = new ZipArchive;

        if ($zip->open($file) === true) {
            $inside = collect(range(0, $zip->numFiles - 1))->map(fn (int $at): string => (string) $zip->getNameIndex($at))->first(fn (string $name): bool => Str::endsWith(Str::lower($name), 'core.psv')) ?? throw new RuntimeException('There is no GNAF_CORE.psv in this file.');
            // Read through a stream, so a name inside the zip can never choose where a file is written.
            $from = $zip->getStream($inside) ?: throw new RuntimeException('The file inside could not be read.');
            $file = "{$folder}/core.psv";
            file_put_contents($file, $from);
            $zip->close();
        }

        if (Artisan::call('places:load', ['file' => $file, '--state' => explode(',', $states)]) !== 0) {
            throw new RuntimeException(trim(Artisan::output()));
        }

        Artisan::queue('search:rebuild');

        return trim(Artisan::output()).' Loaded '.now('Australia/Melbourne')->format('j F Y').", {$states}.";
    }

    private function schools(string $file, SchoolZones $zones, int $year): string
    {
        $zip = new ZipArchive;

        if ($zip->open($file) !== true) {
            throw new RuntimeException('This is not a zip file.');
        }

        $files = [];

        for ($at = 0; $at < $zip->numFiles; $at++) {
            $name = (string) $zip->getNameIndex($at);

            if (Str::endsWith(Str::lower($name), ['.geojson', '.json']) && ($zip->statIndex($at)['size'] ?? 0) < 300 * 1024 ** 2) {
                $files[basename($name)] = (string) $zip->getFromIndex($at);
            }
        }

        $zip->close();

        if ($files === []) {
            throw new RuntimeException('There is no GeoJSON file in this zip.');
        }

        return number_format($zones->load('VIC', $year, $files))." school zones for {$year}. Loaded ".now('Australia/Melbourne')->format('j F Y').'.';
    }
}
