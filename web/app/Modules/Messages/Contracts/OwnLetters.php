<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

use App\Models\User;

/** The emails that HQ wrote itself. */
interface OwnLetters
{
    /** @return array<string, string> key => name */
    public function names(): array;

    /** The bell for the person, and the email when they said yes to news. */
    public function send(string $key, User $to, string $once): bool;
}
