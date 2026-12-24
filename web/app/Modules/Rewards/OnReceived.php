<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Billing\Contracts\Receipts;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;

final class OnReceived
{
    public function __construct(private readonly Features $features, private readonly Receipts $receipts, private readonly Engine $engine) {}

    public function handle(RecordedEvent $event): void
    {
        $receipt = $this->features->audience('rewards.on') === Audience::Off ? null : $this->receipts->find((int) $event->payload['bill']);
        $receipt === null || $this->engine->receive($receipt);
    }
}
