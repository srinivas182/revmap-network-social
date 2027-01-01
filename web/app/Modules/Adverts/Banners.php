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
        return $this->list(BannerPlace::Search);
    }

    public function forStaySearch(): array
    {
        return $this->list(BannerPlace::StaySearch);
    }

    public function forStay(): array
    {
        return $this->first(['middle' => BannerPlace::StayMiddle, 'side' => BannerPlace::StaySide]);
    }

    /** @return list<array{id: int, title: string, picture: string, width: int, height: int}> */
    private function list(BannerPlace $place): array
    {
        return array_values(Banner::showing()->whereJsonContains('places', $place->value)->limit(self::SEARCH)->get()->map($this->show(...))->all());
    }

    public function forHome(): array
    {
        return $this->first(['middle' => BannerPlace::Middle, 'floor' => BannerPlace::Floor, 'side' => BannerPlace::Side]);
    }

    /**
     * @param  array<string, BannerPlace>  $places
     * @return array<string, array{id: int, title: string, picture: string, width: int, height: int}>
     */
    private function first(array $places): array
    {
        $all = Banner::showing()->limit(100)->get();
        $found = [];

        foreach ($places as $name => $place) {
            $one = $all->first(fn (Banner $some): bool => in_array($place->value, $some->places, true));
            $one === null || $found[$name] = $this->show($one);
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
