<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

interface HomeCounts
{
    /** @return array<string, array{suburb: string, homes: int}> postcode => homes that people can see now, and the suburb with most of them */
    public function byPostcode(): array;
}
