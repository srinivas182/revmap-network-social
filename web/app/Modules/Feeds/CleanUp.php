<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;

final class CleanUp extends Command
{
    protected $signature = 'feeds:clean-up';

    protected $description = 'Delete feed files after 90 days';

    public function handle(): int
    {
        Message::query()->where('created_at', '<', now()->subDays(90))->chunkById(200, function ($messages): void {
            foreach ($messages as $message) {
                Storage::disk('local')->delete($message->path);
                $message->delete();
            }
        });

        // Lists, pictures and other things a CRM leaves beside its files.
        $folder = (string) config('feeds.folder');

        foreach (is_dir($folder) ? Finder::create()->files()->notName('/\\.xml$/i')->in($folder)->date('until 7 days ago') : [] as $file) {
            @unlink($file->getPathname());
        }

        return self::SUCCESS;
    }
}
