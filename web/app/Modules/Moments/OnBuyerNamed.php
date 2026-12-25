<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Platform\Events\RecordedEvent;

final readonly class OnBuyerNamed
{
    public function __construct(private Finder $finder) {}

    public function handle(RecordedEvent $event): void
    {
        $event->payload['kind'] === 'home' && $event->payload['subject_id'] !== null && $this->finder->bought((int) $event->payload['subject_id'], (bool) $event->payload['won']);
    }
}
