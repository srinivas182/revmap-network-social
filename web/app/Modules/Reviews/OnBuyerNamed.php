<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Platform\Events\RecordedEvent;

final readonly class OnBuyerNamed
{
    public function __construct(private Proofs $proofs) {}

    public function handle(RecordedEvent $event): void
    {
        $event->payload['kind'] === 'home' && $event->payload['subject_id'] !== null && $event->payload['won'] && $this->proofs->ended((int) $event->payload['subject_id']);
    }
}
