<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** What another module may read about one agency's homes from its CRM. */
interface AgencyListings
{
    /** @return array<string, string> the CRM's own number => address, for homes that are on the market now */
    public function active(int $agencyId, ?string $source = null): array;

    /**
     * How each home of one CRM link stands here: draft, live or removed.
     *
     * @return array<string, array{status: string, reason: string|null, link: string|null}>
     */
    public function standing(int $agencyId, string $source): array;

    /** @return array{source: string, externalId: string}|null which CRM link looks after this home, and its number there */
    public function origin(int $listingId): ?array;

    /** @return array<string, int> CRM link => homes on the market that it looks after */
    public function bySource(int $agencyId): array;

    /**
     * Homes people can see that lack something a buyer looks for.
     *
     * @return list<array{id: int, address: string, missing: list<string>}>
     */
    public function needing(int $agencyId, int $most = 50): array;
}
