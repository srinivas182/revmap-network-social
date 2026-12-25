<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** The whole price of each listing package for one home, before anyone chooses. */
interface HomePrices
{
    /** @return list<array{key: string, name: string, summary: string|null, words: string, now: int, full: int}> cents; empty while packages are off */
    public function forSale(string $kind, int $value): array;
}
