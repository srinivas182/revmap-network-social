<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

interface ListingIntake
{
    /** @return array{result: string, id: int|null} result is new, changed, same, older or unknown */
    public function receive(IncomingListing $incoming): array;
}
