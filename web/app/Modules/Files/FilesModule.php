<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Platform\Modules\Module;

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
        return 'Keeps public photos on Cloudflare R2, or on the server until R2 is on.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function bindings(): array
    {
        return [FileStore::class => Files::class, PictureMaker::class => Pictures::class];
    }
}
