<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;

/** Downloads a photo a CRM names. */
final class PhotoFetcher
{
    private const MOST_BYTES = 40 * 1024 * 1024;

    public function __construct(private readonly OutsideFile $files) {}

    public function fetch(string $url): string
    {
        try {
            return $this->files->fetch($url, self::MOST_BYTES);
        } catch (RefusedFile $problem) {
            throw new BadPhoto($problem->getMessage(), previous: $problem);
        }
    }
}
