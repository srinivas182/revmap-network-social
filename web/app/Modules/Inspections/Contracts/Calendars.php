<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Contracts;

use App\Models\User;

interface Calendars
{
    /** @return array{link: string, google: string, app: string}|null the private address for someone's own calendar, or null while inspections are off */
    public function of(User $user): ?array;
}
