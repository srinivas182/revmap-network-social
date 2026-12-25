<?php

declare(strict_types=1);

namespace App\Modules\Market\Contracts;

/** A range for a home, from sales that anyone can check. */
interface PriceRange
{
    /**
     * @param  array{kind: string, suburb: string, beds: int|null, baths: int|null, cars: int|null, land: int|null}  $facts
     * @param  list<int>  $leftOut
     * @return array{answer: array<string, mixed>|null, problem: string|null, test: array<string, mixed>|null}
     */
    public function ask(array $facts, string $state, array $leftOut = []): array;
}
