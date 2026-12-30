<?php

declare(strict_types=1);

namespace App\Modules\Pulse\Contracts;

/** How often each thing happened on the page of one home, ever. Numbers only, no people. */
interface HomeTotals
{
    /** @return array<string, int> such as save, plan or video => times */
    public function of(int $listingId): array;
}
