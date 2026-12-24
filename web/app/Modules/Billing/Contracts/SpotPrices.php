<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;

/** What an advert spot costs in each postcode. */
interface SpotPrices
{
    /** @return array<int, array{all: int|null, by: array<string, int>, isOn: bool}> spot => the price for all postcodes and the ones with their own, in cents */
    public function now(): array;

    /** A new price from today. Null for the cents takes the own price of a postcode away. Adverts that are paid keep theirs. */
    public function set(User $by, int $spot, ?string $postcode, ?int $cents): void;
}
