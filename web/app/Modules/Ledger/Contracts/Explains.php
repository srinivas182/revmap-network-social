<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

/** A module that puts money into wallets, and can say what it was for. It is tagged with the name of this contract. */
interface Explains
{
    /**
     * @param  list<string>  $topics  as they were given to the ledger; the ones of other modules are left out of the answer
     * @return array<string, list<Reason>> topic => one for each part this member had in it
     */
    public function reasons(int $userId, array $topics): array;
}
