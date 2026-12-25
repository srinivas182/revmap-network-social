<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Platform\Events\RecordedEvent;

final readonly class OnHomeMoved
{
    public function __construct(private Gifts $gifts) {}

    public function handle(RecordedEvent $event): void
    {
        in_array('status', $event->payload['fields'], true) && $this->gifts->moved((int) $event->payload['listing_id'], (string) $event->payload['status']);
    }
}
