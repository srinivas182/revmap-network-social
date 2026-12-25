<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Platform\Events\RecordedEvent;

final readonly class OnPackagePaid
{
    public function __construct(private Gifts $gifts) {}

    public function handle(RecordedEvent $event): void
    {
        foreach ($event->payload['kind'] === 'listing' ? $event->payload['lines'] : [] as $line) {
            $line['subject'] === null || $this->gifts->bought((int) $line['subject'], (string) $line['product']);
        }
    }
}
