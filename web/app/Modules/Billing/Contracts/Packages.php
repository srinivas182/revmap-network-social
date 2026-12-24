<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Whether a home needs a package before people can see it. */
interface Packages
{
    /** False while packages are off, or while none is on sale for this kind of home. */
    public function needed(?int $agencyId, bool $rental, string $kind): bool;

    /** @param list<string> $ids
     * @return array<string, string> package number => name
     */
    public function names(array $ids): array;
}
