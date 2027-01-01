<?php

declare(strict_types=1);

namespace App\Modules\Adverts\Contracts;

/** Banners that SRE puts on the site itself. */
interface SiteBanners
{
    /** @return list<array{id: int, title: string, picture: string, width: int, height: int}> between the homes of a search, the first one first */
    public function forSearch(): array;

    /** @return list<array{id: int, title: string, picture: string, width: int, height: int}> the same in the search for stays */
    public function forStaySearch(): array;

    /** @return array<string, array{id: int, title: string, picture: string, width: int, height: int}> middle and side on the page of a stay */
    public function forStay(): array;

    /** @return array<string, array{id: int, title: string, picture: string, width: int, height: int}> middle, floor and side. An empty place is simply not there. */
    public function forHome(): array;
}
