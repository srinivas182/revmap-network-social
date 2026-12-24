<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Search\Filters;

/**
 * Finds homes. Behind this contract the engine can change, for example to
 * OpenSearch, without a change to any page.
 */
interface SearchEngine
{
    public const COUNT_TO = 1000;

    public function put(PublicHome $home, ?float $lat, ?float $lng, bool $exact): void;

    public function remove(int $listingId): void;

    /** @return list<array<string, mixed>> cards for one page */
    public function find(Filters $filters): array;

    /** Counts up to a limit, because "1,000+" is as useful as 48,211 and much faster. */
    public function count(Filters $filters): int;

    /**
     * Markers for a map. Close homes become one circle, so a phone never draws more than about a hundred.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $box  west, south, east, north
     * @return list<array{lng: float, lat: float, count: int, id: int, price: string}>
     */
    public function pins(Filters $filters, array $box): array;

    /** @return array{0: float, 1: float, 2: float, 3: float}|null the smallest box around every result */
    public function edges(Filters $filters): ?array;

    public function fits(Filters $filters, int $listingId): bool;
}
