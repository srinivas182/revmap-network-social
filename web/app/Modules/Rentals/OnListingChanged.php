<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Platform\Events\RecordedEvent;

final readonly class OnListingChanged
{
    public function __construct(private Desk $desk) {}

    public function handle(RecordedEvent $event): void
    {
        in_array('status', $event->payload['fields'], true) && in_array($event->payload['status'], ['let', 'off_market', 'withdrawn'], true) && $this->desk->close((int) $event->payload['listing_id']);
    }
}
