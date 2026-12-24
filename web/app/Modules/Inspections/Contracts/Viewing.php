<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Contracts;

use App\Models\User;

interface Viewing
{
    /** @return array{open: bool, private: bool} what the page of a home may offer a visitor */
    public function offers(?User $user, int $homeId): array;
}
