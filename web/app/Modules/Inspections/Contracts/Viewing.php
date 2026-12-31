<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Contracts;

use App\Models\User;
use Carbon\CarbonImmutable;

interface Viewing
{
    /** @return array{open: bool, private: bool, hidden: bool, soon: bool} what the page of a home may offer a visitor. Hidden: the times come after signing in and a press */
    public function offers(?User $user, int $homeId): array;

    /** @return list<array{CarbonImmutable, CarbonImmutable}> private visits and open homes this agent runs from now on */
    public function busy(int $agentId): array;
}
