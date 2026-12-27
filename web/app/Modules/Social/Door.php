<?php

declare(strict_types=1);

namespace App\Modules\Social;

/** A company where people connect an account and where a post goes out. */
interface Door
{
    /** Where the person says yes. */
    public function address(string $state): string;

    /**
     * What the person let us use.
     *
     * @return list<array{place: string, id: string, name: string, token: string, seconds: int|null}>
     *
     * @throws Refused
     */
    public function connect(string $code): array;

    /**
     * @return string|null the address of the post
     *
     * @throws Refused
     */
    public function post(Account $account, SocialPost $post): ?string;
}
