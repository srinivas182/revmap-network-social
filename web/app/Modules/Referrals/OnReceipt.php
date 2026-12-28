<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Events\RecordedEvent;

/** A payment came in, went back, or a bank asks for it back. */
final readonly class OnReceipt
{
    public function __construct(private Bonuses $bonuses) {}

    public function handle(RecordedEvent $event): void
    {
        $this->bonuses->look((int) $event->payload['bill']);
    }
}
