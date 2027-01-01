<?php

declare(strict_types=1);

namespace App\Modules\Stays\Contracts;

/** The stays that everyone may see, for the lists that search engines read. */
interface StayPages
{
    /** @return list<array{0: string, 1: string}> path and day of the last change */
    public function all(int $most): array;
}
