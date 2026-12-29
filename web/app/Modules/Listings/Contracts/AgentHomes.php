<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** The homes that everyone can see now, of one agent. */
interface AgentHomes
{
    /** @return list<array{id: int, address: string, price: string}> */
    public function of(int $agentId, bool $isRental): array;
}
