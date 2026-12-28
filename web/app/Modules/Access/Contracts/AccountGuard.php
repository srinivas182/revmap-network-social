<?php

declare(strict_types=1);

namespace App\Modules\Access\Contracts;

use App\Models\User;

/** Lets another module protect an account. */
interface AccountGuard
{
    /** Ends every session and forgets every "keep me signed in". */
    public function signOutEverywhere(User $user): void;

    /** Removes the password and passkeys, so the owner starts again with an email code. */
    public function resetSignIn(User $user): void;

    public function hasStrongSignIn(User $user): bool;

    /**
     * @param  list<string>  $ids
     * @return list<string> those that are still signed in
     */
    public function live(array $ids): array;

    /** On how many devices this person is signed in now. */
    public function signedIn(User $user): int;
}
