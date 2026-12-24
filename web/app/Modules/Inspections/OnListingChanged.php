<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Platform\Events\RecordedEvent;

/** Whatever changes a time, the CRM or a person here, the bookings follow. */
final class OnListingChanged
{
    public function __construct(private readonly Visits $visits) {}

    public function handle(RecordedEvent $event): void
    {
        array_intersect($event->payload['fields'], ['visits', 'status', 'agent_id']) === [] || $this->visits->follow((int) $event->payload['listing_id']);
    }
}
