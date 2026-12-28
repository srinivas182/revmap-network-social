<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Platform\Events\RecordedEvent;

final readonly class OnDropped
{
    public function __construct(private Subscriptions $subscriptions) {}

    public function handle(RecordedEvent $event): void
    {
        foreach ($event->payload['kind'] === 'member' ? $event->payload['subjects'] : [] as $id) {
            $this->subscriptions->failed((int) $id);
        }
    }
}
