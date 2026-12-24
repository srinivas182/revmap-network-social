<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;

/** Turns any photo into three small, private-safe WebP files. */
final class PhotoMaker
{
    public function __construct(private readonly PictureMaker $pictures) {}

    /** @return array{place: string, path: string, width: int, height: int} */
    public function make(int $listingId, string $bytes): array
    {
        try {
            return $this->pictures->make("listings/{$listingId}", $bytes, Media::SIZES);
        } catch (BadPicture $problem) {
            throw new BadPhoto($problem->getMessage());
        }
    }
}
