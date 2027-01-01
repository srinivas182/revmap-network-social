<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Contracts;

use App\Models\User;

/** The Property Card of a home: its address and plain facts, typed once. Only its owner gets it. */
interface OwnerCards
{
    public const WHEN = ['now' => 'Now', 'soon' => 'In the next months', 'later' => 'Later', 'unsure' => 'Not sure'];

    /** @return list<array{id: int, address: string, facts: array<string, mixed>, listing: int|null, isFixed: bool, isForOther: bool}> the newest first */
    public function of(User $user): array;

    /** @return array{id: int, address: string, facts: array<string, mixed>, listing: int|null, isFixed: bool, isForOther: bool}|null */
    public function find(User $user, int $id): ?array;

    /** @param array<string, mixed> $facts checked already: the address, kind and category */
    public function add(User $user, array $facts, bool $isForOther = false): int;

    /** @param array<string, mixed> $facts such as beds, land_m2 or hope. An address that SRE checked stays as it is. */
    public function change(User $user, int $id, array $facts): void;

    /** A card that an agent kept for an owner goes to this owner. */
    public function hand(User $from, int $id, User $to): void;

    /** Takes a card away with all that belongs to it. Not while papers, agents or a listing hang on it: that goes through the seller's own page. */
    public function remove(User $user, int $id): void;
}
