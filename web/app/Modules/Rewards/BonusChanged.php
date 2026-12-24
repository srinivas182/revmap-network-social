<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Platform\Events\DomainEvent;

/** What people who share this home can earn changed. Whole dollars; 0 when there is nothing. */
final readonly class BonusChanged implements DomainEvent
{
    public function __construct(public int $listingId, public int $dollars) {}

    public static function name(): string
    {
        return 'reward.bonus';
    }

    public function payload(): array
    {
        return ['listing_id' => $this->listingId, 'dollars' => $this->dollars];
    }
}
