<?php

declare(strict_types=1);

namespace App\Modules\Adverts\Contracts;

interface AdvertSpots
{
    /** @return array<int, array<string, mixed>> spot number => advert. An empty spot is simply not there. */
    public function forPage(string $postcode): array;

    /** @return array<int, array<string, mixed>> the same for the page of a stay: 1 end, 2 under the photos, 3 and 4 on the right, 6 after the last room */
    public function forStay(string $postcode): array;

    /** @return array<string, mixed>|null the advert between the homes of a search for stays around one place */
    public function forStaySearch(string $postcode): ?array;

    /** @return array{title: string, business: string, postcode: string, userId: int}|null an advert that shows now, and whose owner takes leads */
    public function forQuote(int $id): ?array;

    /** @return list<array<string, mixed>> one advert for each local business, for a suburb page */
    public function local(string $postcode): array;
}
