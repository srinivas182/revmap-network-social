<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** Agents and agencies as the public may see them. Only approved, active people are ever here. */
interface PublicPeople
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{id: int, name: string, slug: string, photo: string|null, headline: string|null, about: string|null, phone: string|null, agencyId: int|null, since: string, worksIn: list<string>, showsCosts: bool}>
     */
    public function agents(array $ids): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, array{id: int, name: string, slug: string, logo: string|null, colour: string|null, about: string|null, phone: string|null, website: string|null, address: string|null, people: list<int>}>
     */
    public function agencies(array $ids): array;

    /** @return list<int> agents whose name, or whose agency's name, has these words */
    public function findAgents(string $words, int $most): array;

    /**
     * Approved community groups with these words in their name.
     *
     * @return array<int, string> the person who looks after the group => its name
     */
    public function findGroups(string $words, int $most): array;

    /**
     * People for the page with agents.
     *
     * @param  string  $kind  sales, buyers or managers
     * @param  string  $order  new, old, a-z or z-a
     * @return list<int>
     */
    public function browse(string $kind, string $order, string $words, int $most, ?Field $field = null): array;

    /**
     * @param  list<int>  $ids
     * @return list<int> those who work with this kind of property, in the same order
     */
    public function working(array $ids, Field $field): array;

    /**
     * @param  string  $order  new, old, a-z or z-a
     * @return list<int>
     */
    public function browseAgencies(string $order, string $words, int $most, ?Field $field = null): array;

    /** @return list<int> the next agents, for a site map */
    public function agentsAfter(int $id, int $most): array;

    /** @return list<int> */
    public function agenciesAfter(int $id, int $most): array;
}
