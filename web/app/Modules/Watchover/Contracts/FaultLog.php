<?php

declare(strict_types=1);

namespace App\Modules\Watchover\Contracts;

use Carbon\CarbonImmutable;

/** What our monitor saw, already without personal details. */
interface FaultLog
{
    /** @return list<array{title: string, place: string, page: string|null, trace: list<string>, version: string, times: int, people: int, first: string, last: string, days: list<array{at: string, total: int}>}> faults behind one item of the list */
    public function of(int $ideaId): array;

    /** @return list<array{title: string, place: string, page: string|null, trace: list<string>, version: string, times: int, people: int, first: string, last: string, days: list<array{at: string, total: int}>}> what went wrong on a page around that time */
    public function near(string $page, CarbonImmutable $at): array;
}
