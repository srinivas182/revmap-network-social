<?php

declare(strict_types=1);

namespace App\Modules\Pulse\Contracts;

use Carbon\CarbonImmutable;

/** How serious people were on the page of one home, between two moments. People are codes, never names. */
interface HomeSteps
{
    /**
     * @return array{opened: int, photos: int, asked: int, visits: int, started: int, offers: int, people: list<array{code: string, level: string, did: list<string>}>} numbers are different people
     */
    public function between(int $listingId, CarbonImmutable $from, CarbonImmutable $to, string $zone): array;
}
