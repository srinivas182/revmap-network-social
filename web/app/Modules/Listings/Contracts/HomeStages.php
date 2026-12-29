<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** The way of a home to the public: early_access, coming_soon and active. */
interface HomeStages
{
    /** @return string|null null when there is no such home */
    public function stage(int $listingId): ?string;

    /** Moves it to the next step by the clock. Nothing happens when the home is somewhere else by now. */
    public function next(int $listingId, string $from, string $to): bool;

    /** A buyer is chosen, or it fell through. A home of a CRM is changed there, so nothing happens here. */
    public function underOffer(int $listingId, bool $isUnder): bool;
}
