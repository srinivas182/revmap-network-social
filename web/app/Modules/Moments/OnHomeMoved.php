<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Platform\Events\RecordedEvent;

final readonly class OnHomeMoved
{
    public function __construct(private Finder $finder) {}

    public function handle(RecordedEvent $event): void
    {
        in_array('status', $event->payload['fields'], true) && $this->finder->moved((int) $event->payload['listing_id'], (string) $event->payload['status']);
    }
}
