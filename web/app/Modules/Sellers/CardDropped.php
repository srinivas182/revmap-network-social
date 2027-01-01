<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Platform\Events\DomainEvent;

/** The owner took their Property Card away. */
final readonly class CardDropped implements DomainEvent
{
    public function __construct(public int $userId, public int $cardId) {}

    public static function name(): string
    {
        return 'card.dropped';
    }

    public function payload(): array
    {
        return ['user_id' => $this->userId, 'card_id' => $this->cardId];
    }
}
