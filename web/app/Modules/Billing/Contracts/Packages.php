<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Whether a home needs a package before people can see it. */
interface Packages
{
    /** False while packages are off, or while none is on sale for this kind of home. */
    public function needed(?int $agencyId, bool $rental, string $kind): bool;

    /** What SRE gives when a home with this package is sold, in cents; null when the package has no sum of its own. */
    public function gift(?string $package): ?int;

    /** @param list<string> $ids
     * @return array<string, string> package number => name
     */
    public function names(array $ids): array;
}
