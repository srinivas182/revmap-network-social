<?php

declare(strict_types=1);

namespace App\Modules\Files\Contracts;

/** Keeps public files such as listing photos: on Cloudflare R2 when Admin has switched it on, on the server until then. */
interface FileStore
{
    /** Saves a file and returns the place it is kept, for reading it later. */
    public function put(string $path, string $contents, string $mime): string;

    public function get(string $place, string $path): ?string;

    public function delete(string $place, string $path): void;

    /** An address on our own domain, so a cache in front can hold it for a year. */
    public function url(string $place, string $path): string;
}
