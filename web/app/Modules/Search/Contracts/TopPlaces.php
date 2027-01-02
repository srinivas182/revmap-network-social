<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/** Homes that someone paid to show first. Search marks them, and never shows one that does not fit what the person asked for. */
interface TopPlaces
{
    /** How many boosted homes may stand on top of the first page. */
    public function most(): int;

    /** @return list<int> homes that stand on top, the first one first */
    public function boosted(): array;

    /** @return list<int> homes whose bonus an agent raised, the last one first; they have no label of their own */
    public function raised(): array;

    /**
     * Homes that show as Featured in every list, with three more photos.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function risen(array $ids): array;

    /** @return list<int> featured homes, the one that was shown least today first */
    public function featured(): array;

    /**
     * Counts what people saw, so each featured home gets the same share.
     *
     * @param  list<int>  $boosted
     */
    public function shown(array $boosted, ?int $featured): void;
}
