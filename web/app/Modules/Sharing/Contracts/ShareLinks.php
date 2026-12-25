<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Contracts;

use App\Models\User;

/** The member's own link to a page, with the words that must stand first. */
interface ShareLinks
{
    /**
     * @param  int|null  $for  a group, 0 for themselves, or null for what they chose last
     * @return array{link: string, ad: string|null, for: int|null, groups: list<array{id: int, name: string}>}
     */
    public function make(User $user, string $path, string $title, ?int $for, bool $remember = true): array;
}
