<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Platform\Events\RecordedEvent;

final readonly class OnHomeEnded
{
    public function __construct(private Proofs $proofs) {}

    public function handle(RecordedEvent $event): void
    {
        in_array('status', $event->payload['fields'], true) && in_array($event->payload['status'], ['sold', 'let'], true) && $this->proofs->ended((int) $event->payload['listing_id']);
    }
}
