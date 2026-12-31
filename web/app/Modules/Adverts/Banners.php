<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Adverts\Contracts\SiteBanners;
use App\Modules\Files\Contracts\FileStore;

final readonly class Banners implements SiteBanners
{
    /** More than this in one list of homes would be too many. */
    private const SEARCH = 3;

    public function __construct(private FileStore $files) {}

    public function forSearch(): array
    {
        return array_values(Banner::showing()->whereJsonContains('places', BannerPlace::Search->value)->limit(self::SEARCH)->get()->map($this->show(...))->all());
    }

    public function forHome(): array
    {
        $all = Banner::showing()->limit(100)->get();
        $found = [];

        foreach ([BannerPlace::Middle, BannerPlace::Floor, BannerPlace::Side] as $place) {
            $one = $all->first(fn (Banner $some): bool => in_array($place->value, $some->places, true));
            $one === null || $found[$place->value] = $this->show($one);
        }

        return $found;
    }

    /** @return array{id: int, title: string, picture: string, width: int, height: int} */
    private function show(Banner $one): array
    {
        $picture = $one->picture ?? ['place' => '', 'path' => '', 'width' => 0, 'height' => 0];

        return ['id' => $one->id, 'title' => $one->title, 'picture' => $this->files->url($picture['place'], "{$picture['path']}-m.webp"), 'width' => $picture['width'], 'height' => $picture['height']];
    }
}
