<?php

declare(strict_types=1);

namespace App\Modules\Listings;

/** A simple floor plan for a sample home. */
final class PlanDrawing
{
    /** @return string a PNG */
    public static function make(int $beds): string
    {
        $page = imagecreatetruecolor(1400, 1000);
        [$white, $wall, $words, $wet] = [imagecolorallocate($page, 255, 255, 255), imagecolorallocate($page, 31, 41, 55), imagecolorallocate($page, 75, 85, 99), imagecolorallocate($page, 232, 240, 254)];
        imagefill($page, 0, 0, (int) $white);
        imagesetthickness($page, 10);
        $rooms = [['Living', 80, 80, 640, 520, false], ['Kitchen', 640, 80, 1000, 380, true], ['Bathroom', 1000, 80, 1320, 380, true], ['Hall', 640, 380, 1320, 520, false]];
        $count = max(1, min(5, $beds));

        foreach (range(1, $count) as $at) {
            $width = intdiv(1240, $count);
            $rooms[] = ["Bed {$at}", 80 + ($at - 1) * $width, 520, $at === $count ? 1320 : 80 + $at * $width, 920, false];
        }

        foreach ($rooms as [$name, $left, $top, $right, $bottom, $isWet]) {
            $isWet && imagefilledrectangle($page, $left, $top, $right, $bottom, (int) $wet);
            imagerectangle($page, $left, $top, $right, $bottom, (int) $wall);
            // The small letters of GD, made larger.
            $label = imagecreatetruecolor(strlen($name) * 9, 16);
            imagefill($label, 0, 0, (int) ($isWet ? $wet : $white));
            imagestring($label, 5, 0, 0, $name, (int) $words);
            $wide = strlen($name) * 9 * 3;
            $scale = min(1, ($right - $left - 40) / $wide);
            imagecopyresampled($page, $label, intdiv($left + $right - (int) ($wide * $scale), 2), intdiv($top + $bottom, 2) - 24, 0, 0, (int) ($wide * $scale), (int) (48 * $scale), strlen($name) * 9, 16);
        }

        ob_start();
        imagepng($page);

        return (string) ob_get_clean();
    }
}
