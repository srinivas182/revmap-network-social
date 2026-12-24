<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

/** The one permanent record of money for members. Nothing here is ever edited. */
interface Ledger
{
    /**
     * Says how things stand now for one topic. The ledger writes the difference as a new posting, or nothing when nothing changed.
     * So a correction is always a new entry, and saying the same thing twice is safe.
     *
     * @param  list<Balance>  $balances  together zero; an account that is not named holds nothing
     */
    public function stand(string $topic, array $balances, string $code, string $words, ?int $by = null): bool;

    /** @return array<value-of<Account>, int> cents for one member */
    public function of(int $userId): array;
}
