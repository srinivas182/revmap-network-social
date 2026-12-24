<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Events\DomainEvent;

/** An agent or a business wrote back. The words are never in an event. */
final readonly class Answered implements DomainEvent
{
    public function __construct(private int $threadId, private ?int $leadId, private int $userId) {}

    public static function name(): string
    {
        return 'inbox.answered';
    }

    public function payload(): array
    {
        return ['thread_id' => $this->threadId, 'lead_id' => $this->leadId, 'user_id' => $this->userId];
    }
}
