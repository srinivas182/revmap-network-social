<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Platform\Events\RecordedEvent;

final readonly class OnListingChanged
{
    public function __construct(private Early $early, private Shop $shop) {}

    public function handle(RecordedEvent $event): void
    {
        if (! in_array('status', $event->payload['fields'], true)) {
            return;
        }

        $id = (int) $event->payload['listing_id'];
        $status = (string) $event->payload['status'];
        $this->early->follow($id, $status);
        $status === 'active' && $this->shop->goOn($id);
        in_array($status, ['sold', 'let', 'withdrawn', 'off_market', 'draft'], true) && $this->shop->end(Boost::query()->where('listing_id', $id), in_array($status, ['sold', 'let'], true) ? 'The home has a new owner or tenant.' : Shop::OFF);
    }
}
