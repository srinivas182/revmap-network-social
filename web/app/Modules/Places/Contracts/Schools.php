<?php

declare(strict_types=1);

namespace App\Modules\Places\Contracts;

interface Schools
{
    /** @return list<array{school: string, stage: string, year: int}> government schools whose zone holds this place */
    public function zonedFor(float $lat, float $lng): array;
}
