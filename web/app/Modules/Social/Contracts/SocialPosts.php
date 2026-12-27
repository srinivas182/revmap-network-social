<?php

declare(strict_types=1);

namespace App\Modules\Social\Contracts;

use App\Models\User;

/** Posts straight to the accounts that a member connected. Only when they press the button, never by itself. */
interface SocialPosts
{
    /** @return list<array{id: int, place: string, name: string, isBroken: bool}>|null null while this is not open for them */
    public function accounts(User $user): ?array;

    /**
     * @param  list<int>  $accounts  that they chose
     * @param  array<string, string>  $words  facebook, instagram and linkedin, with {link} where the link goes
     * @param  callable(string): string  $link  the member's own link for a place, so we count what works
     * @param  string  $picture  an address where Instagram can fetch it
     * @return list<int> the posts that go out now
     */
    public function post(User $user, array $accounts, array $words, callable $link, string $title, string $picture, string $key): array;
}
