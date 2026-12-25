<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Contracts;

/** Every reward of one member, for whoever shows where it came from. */
interface Earnings
{
    /** @return list<array{home: int|null, customer: int|null, who: string, isReady: bool, cents: int, words: string, at: string}> who: sharer, introducer, second or third; cents after refunds */
    public function of(int $userId): array;
}
