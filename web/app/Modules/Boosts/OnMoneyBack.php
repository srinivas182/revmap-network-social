<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Billing\Contracts\Receipts;
use App\Platform\Events\RecordedEvent;

/** All the money went back, so it stops. */
final readonly class OnMoneyBack
{
    public function __construct(private Receipts $receipts, private Shop $shop, private Early $early) {}

    public function handle(RecordedEvent $event): void
    {
        $receipt = $this->receipts->find((int) $event->payload['bill']);

        if ($receipt === null || $receipt->back < $receipt->total) {
            return;
        }

        $receipt->kind === 'early' && $receipt->userId !== null && $this->early->unpaid($receipt->userId, $receipt->billId);
        Boost::query()->where('bill_id', $receipt->billId)->update(['is_owed' => false]);
        $this->shop->end(Boost::query()->where('bill_id', $receipt->billId), 'The money was given back.');
    }
}
