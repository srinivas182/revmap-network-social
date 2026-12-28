<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Platform\Events\RecordedEvent;

final readonly class OnReceipt
{
    public function __construct(private Shares $shares) {}

    public function handle(RecordedEvent $event): void
    {
        $this->shares->look((int) $event->payload['bill']);
    }
}
