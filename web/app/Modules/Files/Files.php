<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Remembers where each file was put, so switching R2 on never loses older ones. */
final class Files implements FileStore
{
    private const SERVER = 's';

    private const R2 = 'r';

    public function __construct(private readonly Credentials $credentials) {}

    public function put(string $path, string $contents, string $mime): string
    {
        $place = $this->credentials->for('cloudflare-r2') === null ? self::SERVER : self::R2;

        if (! $this->disk($place)->put($path, $contents, ['ContentType' => $mime])) {
            throw new RuntimeException('Could not save the file.');
        }

        return $place;
    }

    public function get(string $place, string $path): ?string
    {
        return $this->disk($place)->get($path);
    }

    public function delete(string $place, string $path): void
    {
        $this->disk($place)->delete($path);
    }

    public function url(string $place, string $path): string
    {
        return "/media/{$place}/{$path}";
    }

    private function disk(string $place): Filesystem
    {
        if ($place === self::SERVER) {
            return Storage::disk('media');
        }

        $keys = $this->credentials->for('cloudflare-r2') ?? throw new RuntimeException('Cloudflare R2 is switched off, and this file is kept there.');

        return Storage::build([
            'driver' => 's3', 'key' => $keys['access_key_id'], 'secret' => $keys['secret_access_key'], 'region' => 'auto', 'bucket' => $keys['bucket'],
            'endpoint' => "https://{$keys['account_id']}.r2.cloudflarestorage.com", 'use_path_style_endpoint' => true, 'throw' => true,
        ]);
    }
}
