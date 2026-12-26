<?php

declare(strict_types=1);

namespace App\Modules\Reviews\Contracts;

use App\Models\User;

/** What people who dealt with an agent say. */
interface AgentStars
{
    /**
     * @param  list<int>  $agents
     * @return array<int, array{average: float, count: int}> agent => stars; an agent without a review is not in it; empty while reviews are off
     */
    public function of(array $agents): array;

    /** @return array<string, mixed>|null everything the page of an agent shows; null while reviews are off */
    public function page(int $agentId, ?User $visitor): ?array;
}
