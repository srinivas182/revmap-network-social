<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions\Contracts;

/** What a member gets because people under them paid a subscription. */
interface SubscriptionShares
{
    /** @return array{on: bool, levels: list<string>, ready: int, coming: int, payments: list<array{id: int, person: int, level: int, share: string, cents: int, at: string, readyAt: string, isReady: bool}>} */
    public function of(int $userId): array;
}
