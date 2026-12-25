<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use Carbon\CarbonImmutable;

/** Homes that fit what someone looks for, for a module that keeps a wish of its own. */
interface HomeMatcher
{
    /**
     * Only what search understands. Anything else is left out.
     *
     * @param  array<string, mixed>  $wish
     * @return array<string, mixed>
     */
    public function clean(array $wish): array;

    /** @param array<string, mixed> $wish */
    public function words(array $wish): string;

    /**
     * @param  array<string, mixed>  $wish
     * @return array{total: int, homes: list<array<string, mixed>>}
     */
    public function find(array $wish, int $page = 1): array;

    /** @param array<string, mixed> $wish */
    public function fits(array $wish, int $listingId): bool;

    /**
     * @param  array<string, mixed>  $wish
     * @return list<int> homes that fit and came after this moment, the newest first
     */
    public function newer(array $wish, CarbonImmutable $at): array;
}
