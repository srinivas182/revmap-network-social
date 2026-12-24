<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

/** Tells open pages of these people to look again. It never carries the news itself. */
interface Live
{
    /** @param list<int> $users */
    public function nudge(array $users, string $what): void;
}
