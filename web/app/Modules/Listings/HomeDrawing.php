<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use GdImage;

/** Simple drawings of a home for the samples, so no photo of a real home is ever needed. */
final class HomeDrawing
{
    public const PARTS = ['front', 'living', 'kitchen', 'garden'];

    private const WALLS = [[238, 226, 205], [214, 224, 230], [201, 216, 205], [235, 208, 190], [245, 243, 238], [190, 200, 214]];

    private const ROOFS = [[92, 74, 72], [58, 72, 88], [120, 66, 52], [74, 88, 78]];

    private GdImage $page;

    private function __construct(private readonly int $seed)
    {
        $this->page = imagecreatetruecolor(1500, 1000);
        imageantialias($this->page, true);
    }

    /** @return string a PNG */
    public static function make(string $part, int $seed): string
    {
        $drawing = new self($seed);
        match ($part) {
            'living' => $drawing->living(), 'kitchen' => $drawing->kitchen(), 'garden' => $drawing->garden(), default => $drawing->front(),
        };
        ob_start();
        imagepng($drawing->page, null, 1);

        return (string) ob_get_clean();
    }

    private function front(): void
    {
        $this->outside();
        $wall = self::WALLS[$this->seed % 6];
        $roof = self::ROOFS[$this->seed % 4];
        $this->box(330, 430, 1130, 780, $wall);
        $this->shape([270, 440, 480, 250, 980, 250, 1190, 440], $roof);
        $this->box(980, 520, 1330, 780, $this->shade($wall, -14));
        $this->shape([950, 530, 1155, 400, 1360, 530], $this->shade($roof, 12));
        $this->box(1020, 590, 1290, 780, [226, 230, 233]);

        foreach ([625, 665, 705, 745] as $y) {
            $this->box(1020, $y, 1290, $y + 4, [196, 202, 207]);
        }

        $this->window(400, 520, 580, 660);
        $this->window(790, 520, 940, 660);
        $this->box(640, 545, 735, 780, self::ROOFS[($this->seed + 1) % 4]);
        $this->round(718, 665, 14, [240, 210, 120]);
        $this->shape([600, 780, 775, 780, 900, 1000, 520, 1000], [214, 208, 198]);
        $this->tree(170, 760, 1.15);
        $this->tree(1430, 740, 0.8);

        foreach ([360, 440, 520, 850, 930] as $x) {
            $this->round($x, 785, 62, [104, 150, 92]);
        }
    }

    private function garden(): void
    {
        $this->outside();
        $this->box(0, 480, 1500, 640, [176, 142, 108]);

        for ($x = 0; $x < 1500; $x += 60) {
            $this->box($x, 480, $x + 4, 640, [146, 114, 84]);
        }

        $this->box(0, 640, 1500, 660, [104, 150, 92]);
        $this->tree(260, 700, 1.4);
        $this->tree(1260, 690, 1.1);

        if ($this->seed % 2 === 0) {
            $this->oval(760, 830, 760, 190, [206, 200, 190]);
            $this->oval(760, 830, 700, 150, [98, 180, 205]);
            $this->oval(700, 815, 300, 30, [150, 212, 228]);
        } else {
            $this->box(560, 760, 960, 785, [150, 110, 78]);
            $this->box(600, 785, 620, 880, [126, 90, 62]);
            $this->box(900, 785, 920, 880, [126, 90, 62]);
            $this->box(520, 830, 1000, 850, [168, 126, 92]);
        }
    }

    private function living(): void
    {
        $this->room();
        $this->window(160, 200, 620, 560);
        $this->box(120, 180, 160, 640, $this->shade(self::WALLS[($this->seed + 2) % 6], -20));
        $this->box(620, 180, 660, 640, $this->shade(self::WALLS[($this->seed + 2) % 6], -20));
        $sofa = [[96, 122, 140], [150, 110, 96], [112, 134, 112], [170, 150, 120]][$this->seed % 4];
        $this->oval(900, 880, 1000, 150, [226, 214, 196]);
        $this->box(720, 560, 1320, 740, $sofa);
        $this->box(680, 620, 760, 820, $this->shade($sofa, -16));
        $this->box(1280, 620, 1360, 820, $this->shade($sofa, -16));
        $this->box(760, 700, 1280, 800, $this->shade($sofa, 14));
        $this->box(800, 610, 920, 710, [236, 196, 120]);
        $this->box(860, 260, 1180, 470, [250, 250, 248]);
        $this->shape([880, 450, 980, 330, 1060, 410, 1110, 360, 1160, 450], [130, 170, 160]);
        $this->box(300, 770, 560, 795, [150, 110, 78]);
        $this->box(320, 795, 335, 890, [126, 90, 62]);
        $this->box(525, 795, 540, 890, [126, 90, 62]);
        $this->round(430, 730, 70, [104, 150, 92]);
    }

    private function kitchen(): void
    {
        $this->room();
        $front = [[70, 92, 108], [240, 240, 236], [116, 134, 116], [196, 170, 140]][$this->seed % 4];

        foreach ([80, 300, 980, 1200] as $x) {
            $this->box($x, 120, $x + 210, 360, $front);
            $this->round($x + 190, 330, 10, [222, 190, 120]);
        }

        $this->window(560, 170, 930, 430);
        $this->box(60, 560, 1440, 590, [236, 234, 230]);

        foreach (range(60, 1240, 230) as $x) {
            $this->box($x, 590, $x + 222, 800, $front);
            $this->box($x + 60, 620, $x + 160, 628, [222, 190, 120]);
        }

        $this->box(1010, 600, 1200, 790, [52, 56, 60]);
        $this->box(1030, 650, 1180, 760, [92, 98, 104]);
        $this->box(735, 480, 748, 560, [180, 186, 190]);
        $this->box(735, 480, 800, 492, [180, 186, 190]);
        $this->round(250, 535, 52, [206, 96, 74]);
        $this->round(300, 540, 42, [226, 170, 80]);
        $this->box(330, 860, 1180, 895, [228, 224, 216]);
        $this->box(370, 895, 1140, 1000, $this->shade($front, -12));
    }

    private function room(): void
    {
        $wall = self::WALLS[($this->seed + 2) % 6];
        $this->box(0, 0, 1500, 700, $this->shade($wall, 6));
        $this->box(0, 690, 1500, 706, [250, 250, 248]);
        $this->box(0, 706, 1500, 1000, [196, 160, 122]);

        for ($y = 740; $y < 1000; $y += 46) {
            $this->box(0, $y, 1500, $y + 2, [174, 138, 102]);
        }
    }

    private function outside(): void
    {
        for ($y = 0; $y < 700; $y += 4) {
            $this->box(0, $y, 1500, $y + 4, [150 + (int) ($y / 9), 200 + (int) ($y / 18), 232]);
        }

        foreach ([[260, 150], [1120, 110], [760, 190]] as [$x, $y]) {
            $this->oval($x + $this->seed % 7 * 20, $y, 230, 60, [250, 252, 254]);
            $this->oval($x + 60 + $this->seed % 7 * 20, $y - 24, 140, 70, [250, 252, 254]);
        }

        $this->box(0, 660, 1500, 1000, [140, 184, 112]);
        $this->box(0, 880, 1500, 1000, [128, 172, 102]);
    }

    private function window(int $x, int $y, int $right, int $bottom): void
    {
        $this->box($x - 12, $y - 12, $right + 12, $bottom + 12, [252, 252, 250]);
        $this->box($x, $y, $right, $bottom, [178, 214, 230]);
        $this->shape([$x, $bottom, $x + (int) (($right - $x) * .6), $y, $right, $y, $x + (int) (($right - $x) * .4), $bottom], [202, 228, 240]);
        $middle = (int) (($x + $right) / 2);
        $this->box($middle - 5, $y, $middle + 5, $bottom, [252, 252, 250]);
    }

    private function tree(int $x, int $y, float $size): void
    {
        $this->box($x - (int) (16 * $size), $y - (int) (140 * $size), $x + (int) (16 * $size), $y + 30, [118, 88, 64]);

        foreach ([[0, -250, 220, [92, 140, 84]], [-70, -190, 170, [104, 152, 92]], [75, -185, 170, [84, 130, 78]]] as [$left, $up, $wide, $colour]) {
            $this->round($x + (int) ($left * $size), $y + (int) ($up * $size), (int) ($wide * $size), $colour);
        }
    }

    /** @param array{int, int, int} $colour */
    private function box(int $x, int $y, int $right, int $bottom, array $colour): void
    {
        imagefilledrectangle($this->page, $x, $y, $right, $bottom, $this->ink($colour));
    }

    /**
     * @param  list<int>  $points
     * @param  array{int, int, int}  $colour
     */
    private function shape(array $points, array $colour): void
    {
        imagefilledpolygon($this->page, $points, $this->ink($colour));
    }

    /** @param array{int, int, int} $colour */
    private function oval(int $x, int $y, int $wide, int $high, array $colour): void
    {
        imagefilledellipse($this->page, $x, $y, $wide, $high, $this->ink($colour));
    }

    /** @param array{int, int, int} $colour */
    private function round(int $x, int $y, int $wide, array $colour): void
    {
        $this->oval($x, $y, $wide, $wide, $colour);
    }

    /**
     * @param  array{int, int, int}  $colour
     * @return array{int, int, int}
     */
    private function shade(array $colour, int $by): array
    {
        return [$this->fit($colour[0] + $by), $this->fit($colour[1] + $by), $this->fit($colour[2] + $by)];
    }

    /** @param array{int, int, int} $colour */
    private function ink(array $colour): int
    {
        return (int) imagecolorallocate($this->page, $this->fit($colour[0]), $this->fit($colour[1]), $this->fit($colour[2]));
    }

    /** @return int<0, 255> */
    private function fit(int $tone): int
    {
        return max(0, min(255, $tone));
    }
}
