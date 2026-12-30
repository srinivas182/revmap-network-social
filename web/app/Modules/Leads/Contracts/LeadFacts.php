<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

use Carbon\CarbonImmutable;

/** What other modules may know about leads. */
interface LeadFacts
{
    /**
     * @param  list<int>  $adverts
     * @return array<int, array{leads: int, answered: int, won: int, value: int}> advert => numbers; value in whole dollars
     */
    public function ofAdverts(array $adverts): array;

    /**
     * @param  list<int>  $adverts
     * @return array<string, int> Monday of the week => leads
     */
    public function weeks(array $adverts, int $weeks): array;

    /** @return array<int, int> agent => leads that need someone when they leave */
    public function held(int $agencyId): array;

    /**
     * Leads of one agency by agent, that came in these days. Waiting is now, whenever they came.
     *
     * @param  list<int>|null  $agents
     * @return array{wait: int|null, agents: array<int, array{leads: int, waiting: int, wait: int|null, won: int}>} wait is the middle time to a first answer, in minutes
     */
    public function tally(int $agencyId, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array;

    /**
     * @param  list<int>|null  $agents
     * @return list<array{id: int, title: string, note: string, at: string|null, agent: int|null}>
     */
    public function records(int $agencyId, string $what, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array;

    /**
     * @param  list<int>|null  $agents
     * @return array<string, int> month such as 2027-01 => leads
     */
    public function byMonth(int $agencyId, CarbonImmutable $from, ?array $agents = null): array;

    /**
     * @param  list<int>|null  $agents
     * @return array<string, int> buyer, tenant, seller or another type => leads that came in these days, the most first
     */
    public function byType(int $agencyId, CarbonImmutable $from, CarbonImmutable $to, ?array $agents = null): array;

    /**
     * @param  list<int>  $homes
     * @return list<int> those that someone asked about since then
     */
    public function asked(array $homes, CarbonImmutable $since): array;

    /**
     * How one home does. Numbers only, so they are safe for anyone who may see the home's page in the office.
     *
     * @return array{all: int, week: int, waiting: int, booked: int, came: int, liked: int, weeks: array<string, int>} weeks: Monday => questions
     */
    public function ofHome(int $listingId): array;

    /**
     * Everyone who asked about a home in these days, without names.
     *
     * @return list<array{user: int|null, day: string, did: list<string>}> did: asked, visit or offer
     */
    public function people(int $listingId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return array<string, int> day => people who asked about this home */
    public function days(int $listingId, int $days): array;

    /** @return list<string> marks such as lead:12 of who bought or rented this home, the same as in the trail of shares */
    public function won(int $listingId): array;

    /** @return list<int> members who bought or rented this home, as the agent marked it */
    public function buyers(int $listingId): array;

    /** Whether the person of this lead wrote to the same agency before this moment, about any home. */
    public function knewBefore(int $leadId, CarbonImmutable $at): bool;

    /** @return array<int, array{name: string, about: string}> members with an open lead at this agent */
    public function clients(int $agentId): array;

    /** @return array{name: string, email: string|null, phone: string|null, message: string|null}|null for the CRM that looks after the home, and nobody else */
    public function forCrm(int $leadId): ?array;

    /** The middle time to a first answer of this agent, in minutes, over 90 days. Null with fewer than five questions. */
    public function answers(int $agentId): ?int;
}
