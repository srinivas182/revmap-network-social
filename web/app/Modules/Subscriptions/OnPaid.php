<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Platform\Events\RecordedEvent;

final readonly class OnPaid
{
    public function __construct(private Subscriptions $subscriptions) {}

    public function handle(RecordedEvent $event): void
    {
        foreach ($event->payload['kind'] === 'member' ? $event->payload['lines'] : [] as $line) {
            $line['subject'] === null || $this->subscriptions->paid((int) $line['subject'], (int) ($line['amount'] ?? 0));
        }
    }
}
