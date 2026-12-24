<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

/** What is on its way to a wallet, and when. The module that pays rewards knows this. */
interface ComingMoney
{
    /** @return list<array{title: string, about: string, cents: int, on: string|null, isHeld: bool}> the soonest first; on is null when it waits for a sale */
    public function for(int $userId): array;
}
