<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Platform\Events\RecordedEvent;

final class OnListingChanged
{
    public function __construct(private readonly Engine $engine) {}

    public function handle(RecordedEvent $event): void
    {
        in_array('status', $event->payload['fields'], true) && $this->engine->moved((int) $event->payload['listing_id'], (string) $event->payload['status']);
    }
}
