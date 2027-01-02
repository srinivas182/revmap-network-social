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

    /** Everything a member ever earned and kept, also what was paid out or held back for tax. In cents. */
    public function earned(int $userId): int;

    /**
     * What moved in the wallet last, the newest first.
     *
     * @return list<array{number: string, at: string, title: string, words: string, why: list<string>, cents: int, left: int}>
     */
    public function recent(int $userId): array;

    /**
     * What payments to the bank are made of: the oldest money in the wallet leaves first.
     *
     * @param  list<string>  $topics  such as payout:12
     * @return array<string, list<array{cents: int, words: string, why: list<string>}>>
     */
    public function madeOf(int $userId, array $topics): array;

    /** What one account holds for one topic, in cents. */
    public function standing(string $topic, Account $account): int;

    /** @return array<value-of<Account>, int> cents for one member */
    public function of(int $userId): array;
}
