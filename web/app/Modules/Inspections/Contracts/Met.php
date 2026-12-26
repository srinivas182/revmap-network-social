<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Contracts;

use Carbon\CarbonImmutable;

/** Who met whom at a home. */
interface Met
{
    /** @return list<array{home: int, agent: int, at: CarbonImmutable}> visits where this person really came, since then */
    public function by(int $personId, CarbonImmutable $since): array;
}
