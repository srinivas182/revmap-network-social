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

    public function put(PublicHome $home, ?float $lat, ?float $lng, bool $exact, bool $isBasic = false): void;

    public function remove(int $listingId): void;

    /**
     * The same search over the homes in Early Access, which stand apart.
     *
     * @param  list<int>|null  $only  the homes that this person may open. Null is only for writing.
     */
    public function early(?array $only = null): self;

    /**
     * @param  list<int>  $tops  homes that already stand on top of the first page
     * @return list<array<string, mixed>> cards for one page
     */
    public function find(Filters $filters, array $tops = []): array;

    /**
     * Which of these homes fit, in the order they came in.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function among(Filters $filters, array $ids): array;

    /**
     * Where a home stands when someone looks at its own suburb, the newest first.
     *
     * @param  list<int>  $boosted  homes that may stand on top, the first one first
     * @return array{place: int, of: int}|null
     */
    public function place(int $listingId, array $boosted, int $most): ?array;

    /**
     * One page and how many there are, in one go. The total stops at one more than COUNT_TO.
     *
     * @param  list<int>  $tops
     * @return array{homes: list<array<string, mixed>>, total: int}
     */
    public function page(Filters $filters, array $tops = []): array;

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

    /**
     * Where these homes stand on the map: longitude first. A home with a hidden address stands in the middle of its suburb.
     *
     * @param  list<int>  $ids
     * @return array<int, array{0: float, 1: float}>
     */
    public function spots(array $ids): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, int> home => its agent
     */
    public function agentsOf(array $ids): array;

    /** @return array<string, int> how many of these homes have each feature */
    public function features(Filters $filters): array;

    /**
     * The homes behind one marker.
     *
     * @param  int  $id  one home, or 0 for all in the box that fit the filters
     * @param  list<float>  $box
     * @return list<array<string, mixed>> cards
     */
    public function near(Filters $filters, int $id, array $box): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, list<string>> the features of each home that people can see
     */
    public function has(array $ids): array;

    public function fits(Filters $filters, int $listingId): bool;
}
