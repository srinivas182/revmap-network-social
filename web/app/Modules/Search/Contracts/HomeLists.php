<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/** Ready lists of homes for pages outside search. Every card is what the public may see. */
interface HomeLists
{
    /** @return list<array<string, mixed>> the newest homes with photos, for the front page */
    public function newest(int $most): array;

    /**
     * @param  string  $who  agent or agency
     * @param  list<string>  $markets
     * @return list<array<string, mixed>>
     */
    public function of(string $who, int $id, array $markets, int $most, ?int $except = null): array;

    /**
     * Homes on the market with photos, for someone who wants to share. First those near homes they like, then those with money set aside for sharers, then new ones.
     *
     * @param  list<int>  $like  homes they saved or shared
     * @param  list<int>  $not  homes to leave out
     * @return list<array<string, mixed>>
     */
    public function toShare(array $like, array $not, int $most): array;

    /**
     * Homes to choose from: by address, suburb, postcode or property number, or simply the newest. Homes for sale and rent come before the ones that are gone.
     *
     * @param  int|null  $agentId  only the homes of this agent
     * @param  int|null  $agencyId  only the homes of this agency
     * @param  bool  $isOthers  turns that around: every home but theirs
     * @return array{homes: list<array<string, mixed>>, more: bool}
     */
    public function pick(string $words, ?int $agentId, ?int $agencyId, int $skip, int $most, bool $isOthers = false): array;

    /**
     * These homes, when people can still see them, in this order.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    public function some(array $ids): array;

    /** @return list<int> the homes this person saved, the newest first */
    public function saved(int $userId): array;

    /** @return array<string, int> buy, rent, sold and let, for an agent or agency; sold and let are the last 12 months */
    public function counts(string $who, int $id): array;

    /** @return array{now: int, done: int, all: int} in how many suburbs an agent or agency has homes now, or sold or let one in the last 12 months */
    public function reach(string $who, int $id): array;

    /** @return list<array<string, mixed>> homes like this one, close to it */
    public function like(int $listingId, int $most): array;

    /**
     * @param  list<string>  $markets
     * @return list<array<string, mixed>>
     */
    public function inSuburb(string $slug, array $markets, int $most): array;

    /** @return array{buy: int, rent: int, sold: int, asking: int|null, rentWeek: int|null, soldPrice: int|null} the middle price, only when 5 or more homes give one */
    public function suburb(string $slug): array;

    /** @return array{total: int, homes: list<array<string, mixed>>} homes in the zone of a school, or close to it */
    public function nearSchool(string $school, string $market, int $most): array;

    /** @return list<int> agents with the most homes in a suburb */
    public function agentsIn(string $slug, int $most): array;

    /** @return list<array{slug: string, homes: int}> suburbs that have homes, the most first */
    public function suburbs(int $most): array;

    /** @return list<array{id: int, slug: string, at: string}> the next homes, for a site map */
    public function map(int $after, int $most): array;

    /**
     * @param  list<int>  $ids
     * @return list<int> which of these homes this person saved
     */
    public function savedBy(int $userId, array $ids): array;

    /** @return list<int> homes that at least this many people saved */
    public function loved(int $least): array;

    /** How many people saved this home. */
    public function saves(int $listingId): int;

    /** @return array{lat: float, lng: float}|null only for a home that shows its address */
    public function place(int $listingId): ?array;

    /** @return array{lat: float, lng: float}|null the middle of the suburb, for a home that does not show its address; never use it for schools or distances */
    public function area(int $listingId): ?array;
}
