<?php

declare(strict_types=1);

namespace App\Modules\Offers\Contracts;

/** What the page of a home may say about offers. */
interface HomeOffers
{
    /**
     * @param  list<int>  $listingIds
     * @return array<int, int> home => round, for the homes that take offers now
     */
    public function among(array $listingIds): array;

    /**
     * @param  list<int>  $listingIds
     * @return array<int, string> home => when its offers close, only where everybody may see the countdown
     */
    public function clocks(array $listingIds): array;

    /** @return array{round: int, endsAt: string, now: string, takes: bool, startsAt: string|null, label: string|null, waits: int|null, zone: string, count: int|null, best: int|null, firm: int|null, values: list<int>|null, clock: bool, hasClock: bool, mine: string|null, isMine: bool}|null null when nobody can offer here; the numbers are null when the rules of this home hide them */
    public function of(int $listingId, ?int $userId): ?array;

    /** @return array{lead: int, price: int}|null the enquiry of the winner, and the price in cents */
    public function winner(int $listingId): ?array;
}
