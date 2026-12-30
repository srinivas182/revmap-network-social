<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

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

    /** @return list<int> homes where this agent stands beside the main agent */
    public function besides(int $agentId): array;

    /** @return array<string, int> CRM link => homes on the market that it looks after */
    public function bySource(int $agencyId): array;

    /** @return array<int, int> agent => homes that need someone when they leave */
    public function held(int $agencyId): array;

    /**
     * The numbers behind the results page, by agent. An open home counts when it has taken place.
     *
     * @param  list<int>|null  $agents  only these
     * @return array<int, array{market: int, added: int, sold: int, value: int, opens: int}> agent, or 0 when a home has none; value in dollars
     */
    public function tally(int $agencyId, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array;

    /**
     * Every home of the agency, also drafts and what ended, by where it stands now.
     *
     * @param  list<int>|null  $agents
     * @return list<array{key: string, label: string, value: int}> in the order of the life of a home
     */
    public function byStatus(int $agencyId, ?array $agents = null): array;

    /**
     * The homes behind one of those numbers.
     *
     * @param  list<int>|null  $agents
     * @return list<array{id: int, title: string, note: string, at: string|null, agent: int|null}>
     */
    public function records(int $agencyId, string $what, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array;

    /**
     * @param  list<int>|null  $agents
     * @return array<string, int> month such as 2027-01 => homes sold
     */
    public function soldByMonth(int $agencyId, CarbonImmutable $from, ?array $agents = null): array;

    /**
     * Homes people can see that lack something a buyer looks for.
     *
     * @return list<array{id: int, address: string, missing: list<string>}>
     */
    public function needing(int $agencyId, int $most = 50): array;
}
