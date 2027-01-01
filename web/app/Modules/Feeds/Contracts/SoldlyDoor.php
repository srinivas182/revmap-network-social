<?php

declare(strict_types=1);

namespace App\Modules\Feeds\Contracts;

/** Knows if something really comes from Soldly. */
interface SoldlyDoor
{
    /** @return array<string, mixed>|null what was sent, or null when the signature is wrong, old or the key is missing */
    public function read(string $body, string $signature): ?array;
}
