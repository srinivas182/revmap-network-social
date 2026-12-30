<?php

declare(strict_types=1);

namespace App\Modules\Groups\Contracts;

use App\Models\User;

/** Who acts for a community group. The group's own account is a member without a person. */
interface GroupAccounts
{
    /**
     * Groups this person shares for, the one they chose first.
     *
     * @return list<array{id: int, account: int, name: string, isManager: bool, isFirst: bool}>
     */
    public function of(User $user): array;

    /** Remembers for whom this person shares: a group, or themselves. */
    public function choose(User $user, ?int $groupId): void;

    /** @return list<User> the people who look after this account; none when it is not a group */
    public function managers(int $accountId): array;

    /**
     * @param  list<int>  $groupIds
     * @return array<int, string> group => its name
     */
    public function named(array $groupIds): array;

    /** @return array{name: string, abn: string}|null the name and ABN of the group behind this account */
    public function business(int $accountId): ?array;

    /** @return list<int> accounts of the groups this person manages */
    public function managed(int $userId): array;

    /** @return list<array{id: int, name: string, slug: string, goal: int, picture: string|null, managers: list<int>}> live groups that raised what they aimed for; the goal in cents */
    public function reached(): array;

    /** A group that would have fewer than two managers without this person. */
    public function needs(User $user): ?string;

    /**
     * Groups that can get money now, those in the suburb of this address first.
     *
     * @return list<array{account: int, name: string, suburb: string|null, isNear: bool}>
     */
    public function near(string $address): array;
}
