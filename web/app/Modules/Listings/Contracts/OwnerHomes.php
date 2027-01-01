<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Models\User;

/** The listing of someone who sells, alone or with an agent. Nothing is typed twice. */
interface OwnerHomes
{
    /** @param list<int> $ids
     * @return array<int, SoldHome>
     */
    public function of(array $ids): array;

    /**
     * A draft that the owner runs without an agent.
     *
     * @param  array<string, mixed>  $fields
     */
    public function start(User $owner, array $fields): int;

    /**
     * A draft for the agent that the owner chose, with what the owner typed already.
     *
     * @param  array<string, mixed>  $fields
     */
    public function forAgent(int $agentId, ?int $agencyId, array $fields, User $by, bool $isRental = false): int;

    /**
     * Adds to a draft what the owner knows of the home. Words and facts that are there already stay as they are.
     *
     * @param  list<string>  $features
     * @param  list<string>  $words  a few lines for the end of the description
     */
    public function fill(int $id, User $by, ?int $building, array $features, array $words): void;

    /** One photo for a draft. The same photo twice is one photo. */
    public function addPhoto(int $id, string $bytes, ?string $caption): void;

    /** The home goes from the owner to an agent, with its photos, its package and its visitors. */
    public function hand(int $id, int $agentId, ?int $agencyId, User $by): void;

    /** The agent wants this seller to pay for the package. Null takes the question back. */
    public function askToPay(int $id, ?int $sellerId): void;

    /** @return bool false when a CRM looks after the home, so it must be taken off there */
    public function takeOff(int $id, User $by): bool;

    /** The package of this home, by number, or null. */
    public function package(int $id): ?string;

    /**
     * An address for sale, written in one way, so the same home is known again.
     *
     * @param  array<string, mixed>  $address  unit, street_number, street, suburb, state, postcode
     */
    public function place(array $address): string;

    /**
     * Another home on SRE at the same address that people can see now.
     *
     * @param  array<string, mixed>  $address
     */
    public function twin(array $address, ?int $except): bool;
}
