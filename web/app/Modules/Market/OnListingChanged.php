<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Platform\Events\RecordedEvent;

final readonly class OnListingChanged
{
    public function __construct(private OwnSales $sales) {}

    public function handle(RecordedEvent $event): void
    {
        $this->sales->refresh((int) $event->payload['listing_id']);
    }
}
