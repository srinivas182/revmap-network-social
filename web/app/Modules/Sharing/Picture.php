<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Sharing\Contracts\Post;
use GdImage;

/** Draws a picture of a home for a post, in the size each network likes. */
final readonly class Picture
{
    /** Width, height, and how much of it is the photo. */
    public const SHAPES = ['square' => [1080, 1080, 700], 'story' => [1080, 1920, 1230], 'wide' => [1200, 630, 720]];

    private const INK = 0x111826;

    private const SOFT = 0x4B5563;

    private const BLUE = 0x0B6BF2;

    public function __construct(private FileStore $files) {}

    public function make(Post $post, string $shape): string
    {
        [$width, $height, $part] = self::SHAPES[$shape];
        $isWide = $shape === 'wide';
        $image = $this->sheet($width, $height);
        $this->photo($image, $post->photos[0] ?? '', $isWide ? $part : $width, $isWide ? $height : $part);
        [$ink, $soft, $blue] = [$this->colour($image, self::INK), $this->colour($image, self::SOFT), $this->colour($image, self::BLUE)];
        [$left, $top, $room, $scale] = $isWide ? [$part + 40, 96, $width - $part - 76, 0.62] : [60, $part + ($shape === 'story' ? 130 : 92), $width - 120, $shape === 'story' ? 1.25 : 1.0];
        // A blue line between the photo and the words, as on the website.
        $isWide ? imagefilledrectangle($image, $part, 0, $part + 9, $height, $blue) : imagefilledrectangle($image, 0, $part, $width, $part + 9, $blue);

        $y = $this->write($image, $post->title, $left, $top, $room, (int) (50 * $scale), $ink, true, 2);
        $y = $this->write($image, $post->about, $left, $y + (int) (14 * $scale), $room, (int) (30 * $scale), $soft, false, $isWide ? 3 : 2);
        $this->write($image, $post->lines[0] ?? '', $left, $y + (int) (26 * $scale), $room, (int) (32 * $scale), $ink, true, 1);
        $this->logo($image, $isWide ? $left : ($shape === 'square' ? $width - 270 : 60), $height - ($isWide ? 96 : ($shape === 'story' ? 230 : 110)), $isWide ? 190 : 210);
        $this->signs($image, $post, $isWide ? $part : $width);
        ob_start();
        imagejpeg($image, null, 88);

        return (string) ob_get_clean();
    }

    /** The top part of one step of a reel: the photo as it is, only cut to fit. */
    public function still(string $photo, int $width, int $height): string
    {
        $image = $this->sheet($width, $height);
        $this->photo($image, $photo, $width, $height);
        ob_start();
        imagejpeg($image, null, 92);

        return (string) ob_get_clean();
    }

    /** What stays in front of the photos of a reel. */
    public function front(Post $post, int $width, int $height, int $part): string
    {
        $image = $this->glass($width, $height);
        imagefilledrectangle($image, 0, $part, $width, $height, $this->colour($image, 0xFFFFFF));
        imagefilledrectangle($image, 0, $part, $width, $part + 9, $this->colour($image, self::BLUE));
        $this->write($image, $post->about, 60, $height - 330, $width - 120, 34, $this->colour($image, self::SOFT), false, 2);
        $this->logo($image, 60, $height - 190, 250);
        $this->signs($image, $post, $width, 150);

        return $this->png($image);
    }

    /** The words that come and go. */
    public function words(string $words, int $width, int $height): string
    {
        $image = $this->glass($width, $height);
        $this->write($image, $words, 60, 96, $width - 120, mb_strlen($words) > 34 ? 54 : 66, $this->colour($image, self::INK), true, 3);

        return $this->png($image);
    }

    /** The last step of a reel says where to look. */
    public function last(Post $post, string $link, int $width, int $height): string
    {
        $image = $this->sheet($width, $height);
        $this->logo($image, intdiv($width - 460, 2), 560, 460);
        $y = $this->write($image, 'See it here', 60, 900, $width - 120, 66, $this->colour($image, self::INK), true, 1, true);
        imagefilledrectangle($image, 90, $y + 6, $width - 90, $y + 146, $this->colour($image, self::BLUE));
        $this->write($image, $link, 120, $y + 92, $width - 240, $this->fit($link, 36, $width - 240), $this->colour($image, 0xFFFFFF), true, 1, true);
        $post->isAd && $this->write($image, 'Ad: whoever shares this may earn a reward.', 60, $y + 260, $width - 120, 30, $this->colour($image, self::SOFT), false, 2, true);
        ob_start();
        imagejpeg($image, null, 92);

        return (string) ob_get_clean();
    }

    /** "Just sold" on the photo, and "Ad" when someone may earn. The law asks that people see that at once. */
    private function signs(GdImage $image, Post $post, int $width, int $top = 32): void
    {
        $x = 32;

        foreach ([[$post->isAd ? 'Ad' : null, 0xFFFFFF, self::INK], [$post->tag, self::BLUE, 0xFFFFFF]] as [$words, $back, $ink]) {
            if ($words !== null) {
                $long = min($width - $x - 32, $this->long($words, 30, true) + 56);
                imagefilledrectangle($image, $x, $top, $x + $long, $top + 68, $this->colour($image, $back));
                $this->write($image, $words, $x + 28, $top + 50, $width, 30, $this->colour($image, $ink), true, 1);
                $x += $long + 14;
            }
        }
    }

    private function sheet(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefill($image, 0, 0, $this->colour($image, 0xFFFFFF));

        return $image;
    }

    private function glass(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagealphablending($image, true);

        return $image;
    }

    private function png(GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 3);

        return (string) ob_get_clean();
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

    private function photo(GdImage $image, string $address, int $width, int $height): void
    {
        $bytes = null;

        // The largest size of our own photo first.
        foreach (array_unique([(string) preg_replace('/-[sm]\.webp$/', '-l.webp', $address), $address]) as $one) {
            $bytes ??= preg_match('#^/media/([sr])/(.+)$#', $one, $found) === 1 ? rescue(fn (): ?string => $this->files->get($found[1], $found[2]), report: false) : null;
        }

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

        return is_file($own) ? $own : base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans'.($isBold ? '-Bold' : '').'.ttf');
    }

    private function colour(GdImage $image, int $hex): int
    {
        return (int) imagecolorallocate($image, ($hex >> 16) & 255, ($hex >> 8) & 255, $hex & 255);
    }
}
