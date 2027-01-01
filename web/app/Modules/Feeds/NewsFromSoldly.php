<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Feeds\Contracts\SoldlyDoor;

final readonly class NewsFromSoldly implements SoldlyDoor
{
    public function __construct(private Soldly $soldly) {}

    public function read(string $body, string $signature): ?array
    {
        return $this->soldly->news($body, $signature);
    }
}
