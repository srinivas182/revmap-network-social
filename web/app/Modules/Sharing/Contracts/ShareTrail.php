<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Contracts;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Who brought this visitor. Leads, sales and rewards ask here, so everyone gives credit the same way. */
interface ShareTrail
{
    /** @return array{link: int, user: int}|null */
    public function of(Request $request): ?array;

    /**
     * @param  list<int>  $links
     * @return array<int, array{title: string, path: string}>
     */
    public function named(array $links): array;

    /** Someone joined. Remembers the link that brought them, when it is a link of the person who introduced them. */
    public function joined(Request $request, User $user): void;

    /**
     * The page whose link brought each of these members.
     *
     * @param  list<int>  $users
     * @return array<int, string> member => the title of the page
     */
    public function broughtBy(array $users): array;

    /**
     * People who joined through links that this member shared for a group. They count for the group.
     *
     * @return array<string, int> name of the group => people
     */
    public function broughtForGroups(int $userId): array;

    /** The person on this page did something about a home. Nothing is kept when no shared link brought them. */
    public function step(int $listingId, string $step, string $person, ?User $user): void;

    /** Someone else says that this person came, or bought it. */
    public function follow(int $listingId, string $step, string $person): void;

    /** @return array{links: int, people: int} how often this home was shared, and how many people came, in these days or ever */
    public function ofHome(int $listingId, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array;

    /**
     * The same for many homes at once, for ever.
     *
     * @param  list<int>  $listingIds
     * @return array<int, array{links: int, people: int}> home => what sharing did, only homes that somebody shared
     */
    public function ofHomes(array $listingIds): array;

    /** @return list<Brought> */
    public function forHome(int $listingId): array;

    /**
     * Links with more new visitors in one hour than people normally bring.
     *
     * @return int the most visitors one of this member's links got in an hour, in the last 90 days
     */
    public function busiestHour(int $userId): int;

    /** The member code of who first shared a home with the person of this lead. Null when nobody did. */
    public function broughtLead(int $listingId, int $leadId): ?string;

    /** @return list<int> other members who used the same browser */
    public function sharesDeviceWith(int $userId): array;

    /**
     * How far the people came that this member or group brought.
     *
     * @return array{links: int, people: int, days: array<string, int>, steps: array<string, int>}
     */
    public function numbers(int $userId): array;

    /** @return list<int> homes this member or group shared, the newest first */
    public function homes(int $userId, int $most): array;

    /** @return array<int, array{links: int, people: int}> member => what they brought for this group, the most first */
    public function helpers(int $accountId): array;

    /** How many different people did something from the same browser, at most, among those this member brought. */
    public function peoplePerDevice(int $userId): int;
}
