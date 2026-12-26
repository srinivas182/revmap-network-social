<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use GdImage;
use Illuminate\Support\Str;

final class Pictures implements PictureMaker
{
    private const MOST_PIXELS = 60_000_000;

    public function __construct(private readonly FileStore $files) {}

    public function make(string $folder, string $bytes, array $sizes): array
    {
        $photo = $this->read($bytes);
        $width = imagesx($photo);
        $height = imagesy($photo);
        $path = "{$folder}/".Str::lower(Str::random(20));
        $place = '';

        foreach ($sizes as $size => $most) {
            $place = $this->files->put("{$path}-{$size}.webp", $this->webp($photo, $most), 'image/webp');
        }

        return ['place' => $place, 'path' => $path, 'width' => $width, 'height' => $height];
    }

    public function clean(string $bytes, int $widest): string
    {
        return $this->webp($this->read($bytes), $widest);
    }

    public function forEmail(string $folder, string $bytes): string
    {
        $photo = $this->read($bytes);
        // Twice as wide as an email, so it is sharp on a phone.
        $width = max(1, min(imagesx($photo), 1200));
        $small = imagescale($photo, $width, -1, IMG_BICUBIC) ?: throw new BadPicture('This photo could not be resized.');
        $sheet = imagecreatetruecolor($width, imagesy($small));
        imagefill($sheet, 0, 0, (int) imagecolorallocate($sheet, 255, 255, 255));
        imagecopy($sheet, $small, 0, 0, 0, 0, $width, imagesy($small));
        ob_start();
        imagejpeg($sheet, null, 84);
        $path = "{$folder}/".Str::lower(Str::random(20)).'.jpg';

        return $this->files->url($this->files->put($path, (string) ob_get_clean(), 'image/jpeg'), $path);
    }

    /** A new picture carries no location or camera details from the old one. */
    private function webp(GdImage $photo, int $most): string
    {
        $small = imagescale($photo, max(1, min(imagesx($photo), $most)), -1, IMG_BICUBIC) ?: throw new BadPicture('This photo could not be resized.');
        imagepalettetotruecolor($small);
        // Logos often have a clear background.
        imagesavealpha($small, true);
        ob_start();
        imagewebp($small, null, 82);

        return (string) ob_get_clean();
    }

    private function read(string $bytes): GdImage
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            throw new BadPicture('This is not a photo we can read.');
        }

        // A tiny file can claim to be enormous and use up the memory.
        if ($info[0] * $info[1] > self::MOST_PIXELS) {
            throw new BadPicture('This photo is too large. Use one under 60 megapixels.');
        }

        $photo = @imagecreatefromstring($bytes) ?: throw new BadPicture('This photo is damaged.');

        return $this->turnUpright($photo, $info[2] === IMAGETYPE_JPEG ? $bytes : null);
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
