<?php

declare(strict_types=1);

namespace App\Modules\Stays\Contracts;

/** How many stays stand in each postcode, for a business that wants to reach their guests. */
interface StayCounts
{
    /** @return array<string, array{suburb: string, homes: int}> postcode => stays that people can see now, and the town with most of them */
    public function byPostcode(): array;
}
