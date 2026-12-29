<?php

declare(strict_types=1);

namespace App\Modules\Access\Contracts;

/** A code to a mobile, so we know that the person with this number is really there. */
interface MobileProof
{
    /** False while no text service is on. Then nobody waits for a code that cannot come. */
    public function canAsk(): bool;

    /** The number as +61412345678, or null when it is not an Australian mobile. */
    public function tidy(string $phone): ?string;

    /** @param string $purpose what it is for, so a code for one thing opens nothing else */
    public function send(string $purpose, string $phone, string $words, ?string $ip): void;

    public function check(string $purpose, string $phone, string $code): bool;
}
