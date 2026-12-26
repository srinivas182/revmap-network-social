<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use GdImage;

/** Draws the picture of an invitation, in the colours, letters and people of the website. */
final class InvitePicture
{
    use Draws;

    /** Changes when the drawing changes, so nobody gets an old picture from memory. */
    public const VERSION = 4;

    public const SHAPES = ['square' => [1080, 1080], 'story' => [1080, 1920], 'wide' => [1200, 630]];

    private const INK = 0x111826;

    /** The colour behind the person in each picture of the website. */
    private const COLOURS = ['agents' => 0x2AA87F, 'buyers' => 0xFC1A28, 'community' => 0x2AA87F, 'sellers' => 0x2BADF3, 'socialisers' => 0xF5A91C];

    private const SIGNS = ['agents' => 'For agents', 'buyers' => 'For buyers', 'community' => 'For community groups', 'sellers' => 'For sellers', 'socialisers' => 'For Socialisers'];

    /** @param array{key: string, who: string, at: int, title: string, about: string, words: string, ask: string} $post */
    public function make(array $post, string $shape, bool $isAd, ?int $width = null): string
    {
        [$w, $h] = self::SHAPES[$shape];
        $colour = self::COLOURS[$post['who']];
        // Three looks, one after the other, so ten posts in a row do not look the same.
        [$back, $ink, $soft, $spot] = [[self::INK, 0xFFFFFF, 0xC9D2E0, $colour], [0xFFFFFF, self::INK, 0x4B5563, $colour], [0x0B5FD9, 0xFFFFFF, 0xDCE9FF, 0xFFFFFF]][$post['at'] % 3];
        $image = $this->sheet($w, $h);
        imagefill($image, 0, 0, $this->colour($image, $back));

        if ($shape === 'wide') {
            return $this->jpeg($this->card($image, $post, $isAd, $ink, $soft, $spot, $colour, $back), $width);
        }

        [$artX, $artY, $artW, $left, $top, $room, $size] = match ($shape) {
            'square' => [90, 505, 900, 70, 205, 940, 60],
            default => [70, 1010, 940, 80, 420, 920, 78],
        };
        $this->round($image, $w - 40, $shape === 'story' ? 80 : 10, 430, $spot, 104);
        $this->round($image, 20, $h - 20, $shape === 'story' ? 520 : 340, $spot, 112);
        $this->dots($image, $w - 200, $shape === 'story' ? 330 : 60, $ink);
        // The person of the website, the house, and the four faces of the home page take turns.
        match ($post['at'] % 3) {
            0 => $this->art($image, $post['who'], $artX, $artY, $artW, $shape !== 'square'),
            1 => $this->house($image, $artX, $artY, $artW, $shape === 'square' ? 440 : (int) ($artW * 0.8)),
            default => $this->people($image, $artX, $artY + ($shape === 'square' ? 90 : 150), $artW),
        };
        $this->signs($image, self::SIGNS[$post['who']], $isAd, $left, $shape === 'story' ? 250 : 70, 26, $colour, $back === 0xFFFFFF);
        $y = $this->write($image, $post['title'], $left, $top + 30, $room, $size, $this->colour($image, $ink), true, 3);
        $this->write($image, $post['about'], $left, $y + 6, $room, (int) ($size * 0.5), $this->colour($image, $soft), false, 2);
        $this->logo($image, $left, $h - ($shape === 'story' ? 200 : 104), 230, $back !== 0xFFFFFF);
        $this->write($image, 'socialrealestate.ai', $w - 420, $h - ($shape === 'story' ? 145 : 52), 400, 26, $this->colour($image, $ink), true, 1);

        return $this->jpeg($image, $width);
    }

    /**
     * The picture of a link. WhatsApp cuts a square out of the middle, so the logo and the headline stand in that square,
     * and only the faces are at the sides.
     *
     * @param  array{title: string, about: string, who: string}  $post
     */
    private function card(GdImage $image, array $post, bool $isAd, int $ink, int $soft, int $spot, int $colour, int $back): GdImage
    {
        $this->round($image, 40, 610, 330, $spot, 108);
        $this->round($image, 1180, 20, 330, $spot, 104);

        foreach ([[0, 34, 60, 200], [1, 70, 330, 210], [2, 966, 100, 200], [3, 930, 360, 210]] as [$who, $x, $y, $size]) {
            $this->face($image, $who, $x, $y, $size);
        }

        $this->logo($image, 445, 40, 310, $back !== 0xFFFFFF);
        $this->signs($image, self::SIGNS[$post['who']], $isAd, 600 - intdiv($this->signsLong(self::SIGNS[$post['who']], $isAd, 19), 2), 182, 19, $colour, $back === 0xFFFFFF);
        $y = $this->write($image, $post['title'], 310, 310, 580, 44, $this->colour($image, $ink), true, 3, true);
        $this->write($image, $post['about'], 310, $y + 2, 580, 22, $this->colour($image, $soft), false, 2, true);

        return $image;
    }

    /** What any page without a photo shows when somebody shares it. */
    public function plain(): string
    {
        $image = $this->sheet(1200, 630);
        $this->round($image, 40, 610, 330, 0x2AA87F, 104);
        $this->round($image, 1180, 20, 330, 0x0D6EFD, 104);

        foreach ([[0, 34, 60, 200], [1, 70, 330, 210], [2, 966, 100, 200], [3, 930, 360, 210]] as [$who, $x, $y, $size]) {
            $this->face($image, $who, $x, $y, $size);
        }

        $this->logo($image, 345, 160, 510);
        $this->write($image, 'Real estate, by word of mouth.', 310, 440, 580, 26, $this->colour($image, 0x4B5563), true, 2, true);

        return $this->jpeg($image);
    }

    private function jpeg(GdImage $image, ?int $width = null): string
    {
        if ($width !== null && $width < imagesx($image)) {
            $image = imagescale($image, $width, (int) (imagesy($image) * $width / imagesx($image)), IMG_BICUBIC) ?: $image;
        }

        ob_start();
        imagejpeg($image, null, 88);

        return (string) ob_get_clean();
    }

    /** The picture of the website on a white card with round corners. */
    private function art(GdImage $image, string $who, int $x, int $y, int $width, bool $isFull): void
    {
        $file = public_path("brand/home/{$who}.webp");
        $art = is_file($file) ? @imagecreatefromwebp($file) : false;
        $height = $art === false ? (int) ($width * 0.42) : min((int) ($width * 0.46), (int) (imagesy($art) * $width / imagesx($art)));

        // The words on this drawing speak of profit. An invitation never does, so that part stays out.
        if ($who === 'socialisers' && $art !== false) {
            $art = imagecrop($art, ['x' => 0, 'y' => 0, 'width' => imagesx($art), 'height' => (int) (imagesy($art) * 0.69)]);
        }

        $isFull && $art !== false && $height = (int) (imagesy($art) * $width / imagesx($art));
        $white = $this->colour($image, 0xFFFFFF);
        $edge = 34;

        foreach ([[$edge, 0], [0, $edge]] as [$a, $b]) {
            imagefilledrectangle($image, $x + $a, $y + $b, $x + $width - $a, $y + $height - $b, $white);
        }

        foreach ([[$x + $edge, $y + $edge], [$x + $width - $edge, $y + $edge], [$x + $edge, $y + $height - $edge], [$x + $width - $edge, $y + $height - $edge]] as [$cx, $cy]) {
            $this->round($image, $cx, $cy, $edge * 2, 0xFFFFFF, 0);
        }

        if ($art !== false) {
            // As large as fits, with the whole person in it.
            $scale = min(($width - 40) / imagesx($art), ($height - 16) / imagesy($art));
            [$w, $h] = [(int) (imagesx($art) * $scale), (int) (imagesy($art) * $scale)];
            imagecopyresampled($image, $art, $x + intdiv($width - $w, 2), $who === 'socialisers' ? $y + $height - $h : $y + intdiv($height - $h, 2), 0, 0, $w, $h, imagesx($art), imagesy($art));
        }
    }

    private function house(GdImage $image, int $x, int $y, int $width, int $height): void
    {
        $file = public_path('brand/login.webp');
        $art = is_file($file) ? @imagecreatefromwebp($file) : false;

        if ($art !== false) {
            $scale = min($width / imagesx($art), $height / imagesy($art));
            [$w, $h] = [(int) (imagesx($art) * $scale), (int) (imagesy($art) * $scale)];
            imagecopyresampled($image, $art, $x + intdiv($width - $w, 2), $y + intdiv($height - $h, 2), 0, 0, $w, $h, imagesx($art), imagesy($art));
        }
    }

    /** The four faces of the home page, in circles that touch, as friends on a photo. */
    private function people(GdImage $image, int $x, int $y, int $width): void
    {
        // Four circles that lie a little over each other fill the width.
        $size = max(1, (int) ($width / 3.4));

        foreach (range(0, 3) as $at) {
            $this->face($image, $at, $x + (int) ($at * $size * 0.8), $y + ($at % 2 === 0 ? 0 : (int) ($size * 0.16)), $size);
        }
    }

    private function face(GdImage $image, int $who, int $left, int $top, int $size): void
    {
        $file = public_path('brand/hero.webp');
        $hero = is_file($file) ? @imagecreatefromwebp($file) : false;

        if ($hero === false) {
            return;
        }

        [$cx, $cy, $r] = [[221, 262, 132], [208, 556, 146], [1460, 416, 134], [1374, 745, 190]][$who];
        $big = max(1, $size * 2);
        $face = imagecreatetruecolor($big, $big);
        imagealphablending($face, false);
        imagesavealpha($face, true);
        imagefill($face, 0, 0, (int) imagecolorallocatealpha($face, 255, 255, 255, 127));
        $photo = imagecreatetruecolor($big, $big);
        imagecopyresampled($photo, $hero, 0, 0, $cx - $r, $cy - $r, $big, $big, $r * 2, $r * 2);

        for ($line = 0; $line < $big; $line++) {
            $half = (int) sqrt(max(0, $size ** 2 - ($line - $size) ** 2));
            $half > 0 && imagecopy($face, $photo, $size - $half, $line, $size - $half, $line, $half * 2, 1);
        }

        $this->round($image, $left + intdiv($size, 2), $top + intdiv($size, 2), $size + 16, 0xFFFFFF, 0);
        imagecopyresampled($image, $face, $left, $top, 0, 0, $size, $size, $big, $big);
    }

    private function signsLong(string $words, bool $isAd, int $size): int
    {
        return $this->long($words, $size, true) + (int) ($size * 1.8) + ($isAd ? $this->long('Ad', $size, true) + (int) ($size * 1.8) + 14 : 0);
    }

    private function signs(GdImage $image, string $words, bool $isAd, int $x, int $y, int $size, int $colour, bool $isWhite): void
    {
        foreach ([[$isAd ? 'Ad' : null, $isWhite ? self::INK : 0xFFFFFF, $isWhite ? 0xFFFFFF : self::INK], [$words, $colour, $colour === 0xF5A91C ? self::INK : 0xFFFFFF]] as [$text, $back, $ink]) {
            if ($text !== null) {
                [$long, $high] = [$this->long($text, $size, true) + (int) ($size * 1.8), (int) ($size * 2.3)];
                imagefilledrectangle($image, $x + intdiv($high, 2), $y, $x + $long - intdiv($high, 2), $y + $high, $this->colour($image, $back));
                $this->round($image, $x + intdiv($high, 2), $y + intdiv($high, 2), $high + 1, $back, 0);
                $this->round($image, $x + $long - intdiv($high, 2), $y + intdiv($high, 2), $high + 1, $back, 0);
                $this->write($image, $text, $x + (int) ($size * 0.9), $y + (int) ($size * 1.65), 900, $size, $this->colour($image, $ink), true, 1);
                $x += $long + 14;
            }
        }
    }

    private function dots(GdImage $image, int $x, int $y, int $ink): void
    {
        foreach (range(0, 14) as $at) {
            $this->round($image, $x + ($at % 5) * 34, $y + intdiv($at, 5) * 34, 9, $ink, 70);
        }
    }

    /** A circle with a smooth edge: drawn three times too large, then made small. */
    private function round(GdImage $image, int $x, int $y, int $size, int $hex, int $clear): void
    {
        $big = max(1, $size * 3);
        $spot = imagecreatetruecolor($big, $big);
        imagealphablending($spot, false);
        imagesavealpha($spot, true);
        [$r, $g, $b] = [($hex >> 16) & 255, ($hex >> 8) & 255, $hex & 255];
        imagefill($spot, 0, 0, (int) imagecolorallocatealpha($spot, $r, $g, $b, 127));
        imagefilledellipse($spot, intdiv($big, 2), intdiv($big, 2), $big - 2, $big - 2, (int) imagecolorallocatealpha($spot, $r, $g, $b, max(0, min(127, $clear))));
        imagecopyresampled($image, $spot, $x - intdiv($size, 2), $y - intdiv($size, 2), 0, 0, $size, $size, $big, $big);
    }
}
