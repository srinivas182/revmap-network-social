<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RemovePhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $mediaId)
    {
        $this->onQueue('photos');
    }

    public function handle(FileStore $files): void
    {
        $media = Media::query()->find($this->mediaId);

        if ($media === null) {
            return;
        }

        if ($media->path !== null && $media->place !== null) {
            foreach (array_keys(Media::SIZES) as $size) {
                $files->delete($media->place, "{$media->path}-{$size}.webp");
            }
        }

        $media->delete();
    }
}
