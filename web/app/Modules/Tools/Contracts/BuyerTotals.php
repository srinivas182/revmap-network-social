<?php

declare(strict_types=1);

namespace App\Modules\Tools\Contracts;

/** What buyers think of a home, all of them together. Never one person, and never on a public page. */
interface BuyerTotals
{
    /** With fewer people an agent could guess who said what. */
    public const ENOUGH = 5;

    /** @return array{isEnough: bool, score: float|null, people: int|null, parts: array<string, float>, liked: list<string>, worries: list<string>}|null null when the tool is off */
    public function of(int $listingId): ?array;
}
