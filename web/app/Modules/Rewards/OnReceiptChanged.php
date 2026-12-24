<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Billing\Contracts\Receipts;
use App\Platform\Events\RecordedEvent;

/** Also when rewards are switched off: a refund must never leave a reward behind. */
final class OnReceiptChanged
{
    public function __construct(private readonly Receipts $receipts, private readonly Engine $engine) {}

    public function handle(RecordedEvent $event): void
    {
        $receipt = $this->receipts->find((int) $event->payload['bill']);
        $receipt === null || $this->engine->changed($receipt);
        Source::query()->where(['bill_id' => $event->payload['bill'], 'kind' => 'listing'])->whereNotNull('subject_id')->distinct()->pluck('subject_id')->each(fn (int $home) => $this->engine->bonus($home));
    }
}
