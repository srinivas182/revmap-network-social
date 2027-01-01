<?php

declare(strict_types=1);

namespace App\Modules\Records\Contracts;

use App\Models\User;

/** The homes that somebody lives in or owns, as their own Property Card has them. Only for that person. */
interface OwnHomes
{
    /** @return array<int, array{id: int, address: string, suburb: string, state: string, postcode: string, photo: string|null, beds: int|null, baths: int|null, cars: int|null, land: int|null, house: int|null, rooms: list<array{name: string, area: float}>}> by the number of the card */
    public function of(User $user): array;
}
