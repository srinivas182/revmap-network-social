<?php

declare(strict_types=1);

namespace App\Modules\Adverts\Contracts;

interface AdvertSpots
{
    /** @return array<int, array<string, mixed>> spot number => advert. An empty spot is simply not there. */
    public function forPage(string $postcode): array;

    /** @return list<array<string, mixed>> one advert for each local business, for a suburb page */
    public function local(string $postcode): array;
}
