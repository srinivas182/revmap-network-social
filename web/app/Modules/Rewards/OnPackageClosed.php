<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Platform\Events\RecordedEvent;

final class OnPackageClosed
{
    public function __construct(private readonly Engine $engine) {}

    public function handle(RecordedEvent $event): void
    {
        $this->engine->closed((int) $event->payload['listing_id'], (bool) $event->payload['sold']);
    }
}
