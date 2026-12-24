<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

/** Picks up files that a CRM left by FTP. A file still being written is left for the next minute. */
final class CollectFiles extends Command
{
    protected $signature = 'feeds:collect';

    protected $description = 'Take in files left by FTP, and restart anything that was interrupted';

    public function handle(Inbox $inbox): int
    {
        $folder = (string) config('feeds.folder');

        foreach (is_dir($folder) ? Finder::create()->files()->name('/\.xml$/i')->in($folder)->sortByModifiedTime()->date('until 20 seconds ago') : [] as $file) {
            // Taken first, then removed: a crash between the two only means a harmless second copy.
            rescue(function () use ($inbox, $file): void {
                if ($file->getSize() > 0 && $file->getSize() <= Inbox::MOST_BYTES) {
                    // A file in an agency's own folder is theirs, whatever code is written in it.
                    $box = preg_match('#^box/(\\d+)/#', $file->getRelativePathname(), $part) === 1 ? Connection::query()->find((int) $part[1]) : null;
                    $inbox->take($file->getContents(), 'folder', $box === null ? $file->getRelativePathname() : $file->getFilename(), $box);
                }

                unlink($file->getPathname());
            });
        }

        Message::query()->where('status', 'waiting')->where('created_at', '<', now()->subMinutes(5))->limit(200)->pluck('id')->each(fn (string $id) => ReadMessage::dispatch($id));
        Item::query()->where('status', 'waiting')->where('created_at', '<', now()->subMinutes(5))->distinct()->pluck('connection_id')->each(fn (int $id) => RunLane::dispatch($id));

        return self::SUCCESS;
    }
}
