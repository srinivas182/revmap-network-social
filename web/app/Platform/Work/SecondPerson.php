<?php

declare(strict_types=1);

namespace App\Platform\Work;

use App\Models\User;
use App\Platform\Roles\StaffArea;

/** Two people for a sensitive change: one asks, another agrees. */
interface SecondPerson
{
    /** False when it is off, or when nobody else may open this part of Admin. Then one person can still work. */
    public function isNeeded(User $by, StaffArea $area): bool;

    /**
     * @param  string  $action  a key from Module::sensitive()
     * @param  array<string, mixed>  $data  never a password or a key
     * @return string what the person who asked reads: who can agree, and where
     */
    public function ask(User $by, StaffArea $area, string $action, array $data, string $title, string $detail, string $reason): string;
}
