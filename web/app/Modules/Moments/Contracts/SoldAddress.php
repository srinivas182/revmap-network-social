<?php

declare(strict_types=1);

namespace App\Modules\Moments\Contracts;

/** What the seller said about showing the full address of a home that is sold or leased. */
interface SoldAddress
{
    /** Null while nobody was asked. Then only the suburb is shown on posts. */
    public function mayAddress(int $home): ?bool;
}
