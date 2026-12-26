<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** What stands under an email that a person wrote. Everyone has one from the start, made from their profile. */
interface Signatures
{
    /** @return array{look: string, closing: string, name: string, title: string, line: string|null, phone: string|null, email: string, address: string|null, calendar: string|null, photo: string|null, logo: string|null, colour: string, agency: string|null, links: array<string, string>}|null null when they switched it off */
    public function of(int $userId): ?array;
}
