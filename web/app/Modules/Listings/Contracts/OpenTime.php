<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/** One open home, with what a visitor and an agent need to know. */
final readonly class OpenTime
{
    public function __construct(public int $id, public int $homeId, public CarbonImmutable $start, public CarbonImmutable $end, public VisitHome $home) {}
}
