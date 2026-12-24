<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use GdImage;
use Illuminate\Support\Str;

/** Turns any photo into three small, private-safe WebP files. */
final class PhotoMaker
{
    private const MOST_PIXELS = 60_000_000;

    public function __construct(private readonly FileStore $files) {}

    /** @return array{place: string, path: string, width: int, height: int} */
    public function make(int $listingId, string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new BadPhoto('This is not a photo we can read.');
        }

        // A tiny file can claim to be enormous and use up the memory.
        if ($info[0] * $info[1] > self::MOST_PIXELS) {
            throw new BadPhoto('This photo is too large. Use one under 60 megapixels.');
        }

        $photo = @imagecreatefromstring($bytes) ?: throw new BadPhoto('This photo is damaged.');
        $photo = $this->turnUpright($photo, $info[2] === IMAGETYPE_JPEG ? $bytes : null);
        $width = imagesx($photo);
        $height = imagesy($photo);
        $path = "listings/{$listingId}/".Str::lower(Str::random(20));
        $place = '';

        foreach (Media::SIZES as $size => $most) {
            // A new picture carries no location or camera details from the old one.
            $small = imagescale($photo, max(1, min($width, $most)), -1, IMG_BICUBIC) ?: throw new BadPhoto('This photo could not be resized.');
            imagepalettetotruecolor($small);
            ob_start();
            imagewebp($small, null, 82);
            $place = $this->files->put("{$path}-{$size}.webp", (string) ob_get_clean(), 'image/webp');
        }

        return ['place' => $place, 'path' => $path, 'width' => $width, 'height' => $height];
    }

    private function turnUpright(GdImage $photo, ?string $jpeg): GdImage
    {
        $exif = $jpeg === null ? false : @exif_read_data('data://image/jpeg;base64,'.base64_encode(substr($jpeg, 0, 262_144)));
        $turn = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0
        };

        return $turn === 0 ? $photo : (imagerotate($photo, $turn, 0) ?: $photo);
    }
}
