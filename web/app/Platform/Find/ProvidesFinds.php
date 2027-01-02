<?php

declare(strict_types=1);

namespace App\Platform\Find;

use App\Platform\Roles\StaffArea;

/** A module lets SRE find its things with the search at the top. */
interface ProvidesFinds
{
    /** What these things are called, such as People. */
    public function label(): string;

    /** Only staff with this part of Admin see them. */
    public function area(): StaffArea;

    /**
     * @param  string  $words  two letters or more
     * @return list<Found> the best few, newest first
     */
    public function find(string $words, int $most): array;
}
