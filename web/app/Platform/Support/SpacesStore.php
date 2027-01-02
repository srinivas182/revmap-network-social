<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/** One store at DigitalOcean Spaces in Sydney. The files never leave Australia, and nobody opens one without our key. */
final class SpacesStore
{
    /** The host of the site that owns a store stands here, so stage can never write into the store of the live site. */
    public const MARK = '.sre-site';

    public static function disk(string $bucket, string $key, string $secret): FilesystemAdapter
    {
        $disk = Storage::build([
            'driver' => 's3', 'key' => $key, 'secret' => $secret, 'region' => 'us-east-1', 'bucket' => $bucket, 'endpoint' => (string) config('files.spaces'), 'use_path_style_endpoint' => (bool) config('files.spaces-path-style'),
            'throw' => true, 'retries' => 1, 'http' => ['timeout' => 60, 'connect_timeout' => 5],
        ]);
        assert($disk instanceof FilesystemAdapter);

        return $disk;
    }

    /** Where a stranger would look for a file. */
    public static function address(string $bucket, string $path): string
    {
        $host = (string) parse_url((string) config('files.spaces'), PHP_URL_HOST);

        return "https://{$bucket}.{$host}/{$path}";
    }

    public static function site(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }
}
