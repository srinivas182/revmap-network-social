<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Contracts;

use App\Models\User;

/** What the page of a home may say about Early Access. */
interface EarlyHomes
{
    /** @return array{suburb: string, opens: string, members: string|null, slug: string, beds: int|null}|null beds: only when the agent shows it as Coming soon. members: when paid members may see it, null when they may now. Null when the home is in Early Access and members may see it */
    public function closed(int $listingId): ?array;

    /**
     * The days that the agent wants, kept until these homes start in Early Access.
     *
     * @param  list<int>  $listingIds
     */
    public function plan(array $listingIds, int $agents, int $members, int $soon, bool $isTeased = false): void;

    /** @return array{agents: int, early: int, soon: int, all: int} the days when nobody chooses, and the days of the whole campaign */
    public function usual(): array;

    /** @return array{invite: bool, left: int, mark: string|null} what this person may do on the page of a home in Early Access, and the words across its photos */
    public function guest(int $listingId, ?User $user): array;

    /** A paid member, or an agent or buyers agent with a subscription. */
    public function hasKey(?User $user): bool;

    /** @return list<int> the homes in Early Access that this person may open now, with a membership, an invitation or a subscription */
    public function open(?User $user): array;

    /**
     * @param  list<int>  $listingIds
     * @return array<int, array{opens: string, members: string|null}> when each one opens for everyone, and for members when only agents see it now
     */
    public function days(array $listingIds): array;

    /**
     * Homes that the agent shows as Coming soon, and the ones that this person may open now: no street, no price and no photo.
     *
     * @param  list<string>  $places  slugs of suburbs, and none means everywhere
     * @return list<array{id: int|null, suburb: string, state: string, beds: int|null, opens: string}> id: only when this person may open it. The first ones to open come first
     */
    public function soon(?User $user, array $places = [], int $most = 6): array;

    /** @return string|null when it opens for everyone */
    public function opens(int $listingId): ?string;
}
