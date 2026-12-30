<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

/** An owner buys a package first, and chooses an agent after. */
interface PrepaidPackages
{
    /** Payments are open and there is a package to sell. */
    public function isOpen(User $user): bool;

    /**
     * Makes the order and gives the address of the page to pay.
     *
     * @param  string  $place  the address written in one way
     * @param  string  $kind  the kind of property
     * @param  int  $value  the price the owner hopes for, in dollars
     * @param  string  $back  where the owner returns, a path on this site
     */
    public function buy(User $user, string $place, string $address, string $kind, int $value, string $campaign, string $back, bool $settlement = false): string;

    /** @return array{name: string}|null the lender, when this person may pay at settlement */
    public function settlement(User $user): ?array;

    /**
     * @param  list<int>  $userIds
     * @return array<string, string> "user#place" => the name of the package that waits for a listing
     */
    public function names(array $userIds): array;

    /** @return array{name: string, bill: int, on: string, paid: int, rest: int, back: int, lender: bool}|null a package that is paid and not used yet. lender: a lender paid it. back: cents that can still go back */
    public function of(int $userId, string $place): ?array;

    /** All the money goes back, while the home was never listed (Wes, 30 December 2026). Gives the cents. */
    public function giveBack(User $user, string $place): int;
}
