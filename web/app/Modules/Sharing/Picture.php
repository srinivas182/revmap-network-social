<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Files\Contracts\FileStore;
use GdImage;

/** Draws a picture of a home for a post, in the size each network likes. */
final readonly class Picture
{
    /** Width, height, and how much of it is the photo. */
    public const SHAPES = ['square' => [1080, 1080, 700], 'story' => [1080, 1920, 1230], 'wide' => [1200, 630, 720]];

    public function __construct(private FileStore $files) {}

    /** @param array<string, mixed> $card */
    public function make(array $card, string $shape, bool $isAd): string
    {
        [$width, $height, $part] = self::SHAPES[$shape];
        $isWide = $shape === 'wide';
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, $this->colour($image, 0xFFFFFF));
        $this->photo($image, (string) ($card['photos'][0] ?? ''), $isWide ? $part : $width, $isWide ? $height : $part);
        [$ink, $soft, $blue] = [$this->colour($image, 0x111826), $this->colour($image, 0x4B5563), $this->colour($image, 0x0B6BF2)];
        [$left, $top, $room, $scale] = $isWide ? [$part + 40, 96, $width - $part - 76, 0.62] : [60, $part + ($shape === 'story' ? 130 : 92), $width - 120, $shape === 'story' ? 1.25 : 1.0];
        // A blue line between the photo and the words, as on the website.
        $isWide ? imagefilledrectangle($image, $part, 0, $part + 9, $height, $blue) : imagefilledrectangle($image, 0, $part, $width, $part + 9, $blue);

        $y = $this->write($image, (string) $card['price'], $left, $top, $room, (int) (50 * $scale), $ink, true, 2);
        $y = $this->write($image, (string) $card['address'], $left, $y + (int) (14 * $scale), $room, (int) (30 * $scale), $soft, false, 3);
        $rooms = implode('   ', array_filter([$card['beds'] ? "{$card['beds']} bed" : null, $card['baths'] ? "{$card['baths']} bath" : null, $card['cars'] ? "{$card['cars']} car" : null]));
        $this->write($image, $rooms, $left, $y + (int) (26 * $scale), $room, (int) (32 * $scale), $ink, true, 1);
        $this->logo($image, $isWide ? $left : 60, $height - ($isWide ? 96 : ($shape === 'story' ? 230 : 122)), $isWide ? 190 : 250);

        if ($isAd) {
            // The law asks that people see at once that someone may earn from this.
            imagefilledrectangle($image, 32, 32, 146, 100, $this->colour($image, 0xFFFFFF));
            $this->write($image, 'Ad', 60, 82, 200, 30, $ink, true, 1);
        }

        ob_start();
        imagejpeg($image, null, 88);

        return (string) ob_get_clean();
    }

    private function photo(GdImage $image, string $address, int $width, int $height): void
    {
        $bytes = preg_match('#^/media/([sr])/(.+)$#', $address, $found) === 1 ? rescue(fn (): ?string => $this->files->get($found[1], $found[2]), report: false) : null;
        $photo = $bytes === null ? false : @imagecreatefromstring($bytes);

        if ($photo === false) {
            imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $this->colour($image, 0xCFE3F7));

            return;
        }

        // Fills the place, and cuts what is too much on both sides the same.
        [$w, $h] = [imagesx($photo), imagesy($photo)];
        $scale = min($w / $width, $h / $height);
        [$cutW, $cutH] = [(int) ($width * $scale), (int) ($height * $scale)];
        imagecopyresampled($image, $photo, 0, 0, intdiv($w - $cutW, 2), intdiv($h - $cutH, 2), $width, $height, $cutW, $cutH);
    }

    private function logo(GdImage $image, int $x, int $y, int $width): void
    {
        $file = public_path('brand/logo.webp');
        $logo = is_file($file) ? @imagecreatefromwebp($file) : false;
        $logo === false || imagecopyresampled($image, $logo, $x, $y, 0, 0, $width, (int) (imagesy($logo) * $width / imagesx($logo)), imagesx($logo), imagesy($logo));
    }

    /** Writes words in lines that fit. Gives back where the next words may start. */
    private function write(GdImage $image, string $words, int $x, int $y, int $room, int $size, int $colour, bool $isBold, int $lines): int
    {
        $font = $this->font($isBold);
        $wide = fn (string $text): int => ($box = imagettfbbox($size, 0, $font, $text)) === false ? 0 : $box[2] - $box[0];
        $all = [''];

        foreach (explode(' ', $words) as $word) {
            $try = trim(end($all)." {$word}");
            $wide($try) <= $room || end($all) === '' ? $all[count($all) - 1] = $try : $all[] = $word;
        }

        if (count($all) > $lines) {
            $all = array_slice($all, 0, $lines);
            $all[$lines - 1] .= '…';
        }

        foreach ($all as $line) {
            imagettftext($image, $size, 0, $x, $y, $colour, $font, $line);
            $y += (int) ($size * 1.5);
        }

        return $y;
    }

    /** Our own letters when they are there. They stay out of the code while it is public. */
    private function font(bool $isBold): string
    {
        $own = base_path('../mobile/assets/fonts/Silka-'.($isBold ? 'Bold' : 'Medium').'.ttf');

        return is_file($own) ? $own : base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans'.($isBold ? '-Bold' : '').'.ttf');
    }

    private function colour(GdImage $image, int $hex): int
    {
        return (int) imagecolorallocate($image, ($hex >> 16) & 255, ($hex >> 8) & 255, $hex & 255);
    }
}
