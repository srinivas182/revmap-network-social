<?php

declare(strict_types=1);

namespace App\Modules\Offers\Contracts;

/** What the page of a home may say about offers. */
interface HomeOffers
{
    /** @return array{round: int, endsAt: string, now: string, takes: bool, count: int|null, best: int|null, mine: string|null, isMine: bool}|null null when nobody can offer here; the numbers are null when the rules of this home hide them */
    public function of(int $listingId, ?int $userId): ?array;
}
