<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use GdImage;

/** Words, our letters and our logo on a picture. */
trait Draws
{
    private function sheet(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefill($image, 0, 0, $this->colour($image, 0xFFFFFF));

        return $image;
    }

    /** The largest size, up to this one, at which bold words stay on one line. A link that is cut off is no link. */
    private function fit(string $words, int $size, int $room): int
    {
        while ($size > 12 && $this->long($words, $size, true) > $room) {
            $size--;
        }

        return $size;
    }

    private function long(string $words, int $size, bool $isBold): int
    {
        $box = imagettfbbox($size, 0, $this->font($isBold), $words);

        return $box === false ? 0 : $box[2] - $box[0];
    }

    private function logo(GdImage $image, int $x, int $y, int $width, bool $isLight = false): void
    {
        $file = public_path($isLight ? 'brand/logo-light.webp' : 'brand/logo.webp');
        $logo = is_file($file) ? @imagecreatefromwebp($file) : false;
        $logo === false || imagecopyresampled($image, $logo, $x, $y, 0, 0, $width, (int) (imagesy($logo) * $width / imagesx($logo)), imagesx($logo), imagesy($logo));
    }

    /** Writes words in lines that fit. Gives back where the next words may start. */
    private function write(GdImage $image, string $words, int $x, int $y, int $room, int $size, int $colour, bool $isBold, int $lines, bool $isCentred = false): int
    {
        $font = $this->font($isBold);
        $all = [''];

        foreach (explode(' ', $words) as $word) {
            $try = trim(end($all)." {$word}");
            $this->long($try, $size, $isBold) <= $room || end($all) === '' ? $all[count($all) - 1] = $try : $all[] = $word;
        }

        if (count($all) > $lines) {
            $all = array_slice($all, 0, $lines);
            $all[$lines - 1] .= '…';
        }

        foreach ($all as $line) {
            imagettftext($image, $size, 0, $isCentred ? $x + intdiv(max(0, $room - $this->long($line, $size, $isBold)), 2) : $x, $y, $colour, $font, $line);
            $y += (int) ($size * 1.5);
        }

        return $y;
    }

    /** Our own letters when they are there. They stay out of the code while it is public. */
    private function font(bool $isBold): string
    {
        $own = base_path('../mobile/assets/fonts/Silka-'.($isBold ? 'Bold' : 'Medium').'.ttf');

        // The website has the same letters in another kind of file. Most servers can read that too.
        $site = public_path('fonts/silka/silka-'.($isBold ? 'bold' : 'medium').'-webfont.woff2');

        return match (true) {
            is_file($own) => $own, is_file($site) && @imagettfbbox(12, 0, $site, 'a') !== false => $site,
            default => base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans'.($isBold ? '-Bold' : '').'.ttf'),
        };
    }

    private function colour(GdImage $image, int $hex): int
    {
        return (int) imagecolorallocate($image, ($hex >> 16) & 255, ($hex >> 8) & 255, $hex & 255);
    }
}
