<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/** How many people looked at the page of a home. */
interface HomeViews
{
    /** @param string $visitor anything that stays the same for one person today. Only a short-lived mark of it is kept. */
    public function seen(int $listingId, string $visitor): void;

    /** @return array{people: int, views: int} */
    public function between(int $listingId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return array<string, int> day => times the page was opened; a day without any is left out */
    public function each(int $listingId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return array<string, int> day => people */
    public function days(int $listingId, int $days): array;
}
