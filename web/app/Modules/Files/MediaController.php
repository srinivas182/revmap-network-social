<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Files\Contracts\FileStore;
use Illuminate\Http\Response;

/** Sends a public file. Its name changes when it changes, so it may be kept for a year. */
final class MediaController
{
    private const KINDS = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'pdf' => 'application/pdf'];

    public function __invoke(FileStore $files, string $place, string $path): Response
    {
        $body = rescue(fn (): ?string => $files->get($place, $path), report: false);
        abort_if($body === null, 404);

        return response($body, 200, [
            'Content-Type' => self::KINDS[pathinfo($path, PATHINFO_EXTENSION)] ?? abort(404),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
