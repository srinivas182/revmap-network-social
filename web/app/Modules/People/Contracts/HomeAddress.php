<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The address in someone's profile, so nobody types it twice. */
interface HomeAddress
{
    /** @return array{address: string, suburb: string, state: string, postcode: string}|null */
    public function of(int $userId): ?array;

    /** Keeps the first address that a private person typed. Someone who works here has their office there, so nothing changes for them. */
    public function learn(int $userId, string $street, string $suburb, string $state, string $postcode): void;
}
