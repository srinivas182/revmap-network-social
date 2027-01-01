<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Events\RecordedEvent;

final readonly class OnPaid
{
    public function __construct(private Fees $fees) {}

    public function handle(RecordedEvent $event): void
    {
        foreach ($event->payload['kind'] === 'stay' ? $event->payload['lines'] : [] as $line) {
            $line['subject'] === null || $this->fees->paid((int) $line['subject']);
        }
    }
}
