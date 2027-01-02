<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Modules\Module;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;

final class FilesModule extends Module
{
    public function key(): string
    {
        return 'files';
    }

    public function name(): string
    {
        return 'Photos and files';
    }

    public function description(): string
    {
        return 'Keeps photos and private papers on the server, and in a store in Sydney when one is connected.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function commands(): array
    {
        return [Copier::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('files:store')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer()->runInBackground();
    }

    public function boot(): void
    {
        // Every place that saves or opens a file goes on as before. The store stands behind the same folder.
        Storage::extend('kept', function (Application $app, array $config): FilesystemAdapter {
            $plain = Storage::build([...$config, 'driver' => 'local']);
            assert($plain instanceof FilesystemAdapter);
            $kept = new KeptFiles((string) $config['store'], $plain->getAdapter());

            return new FilesystemAdapter(new Filesystem($kept, $config), $kept, $config);
        });
    }

    public function bindings(): array
    {
        return [FileStore::class => Files::class, Stores::class => FarStores::class, PictureMaker::class => Pictures::class];
    }
}
