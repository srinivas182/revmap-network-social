<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Models\User;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;

/** The one place for open homes. A CRM owns the times of its homes; people add times only to homes they typed in here. */
interface OpenTimes
{
    public function home(int $homeId): ?VisitHome;

    public function find(int $id): ?OpenTime;

    /** @return list<OpenTime> of one home, that have not ended */
    public function next(int $homeId): array;

    /** @return list<OpenTime> of this person or agency, in order */
    public function of(User $user, ?RoleContext $role, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return list<array{CarbonImmutable, CarbonImmutable}> open homes this agent runs from now on */
    public function busy(int $agentId): array;

    /** This person may run visits of this home. */
    public function mayRun(User $user, ?RoleContext $role, int $homeId): bool;

    /** @return array<int, string> homes for sale on the site that this person or agency sells, with their address */
    public function sales(User $user, ?RoleContext $role, bool $isRental = false): array;

    /** @return array<int, string> homes where this person may add times themselves */
    public function homes(User $user, ?RoleContext $role): array;

    /** Adds, moves or takes away a time that a person made here. */
    public function put(int $homeId, ?int $id, CarbonImmutable $start, CarbonImmutable $end): int;

    public function drop(int $id): void;
}
