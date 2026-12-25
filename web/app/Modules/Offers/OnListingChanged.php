<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Platform\Events\RecordedEvent;

/** A home that leaves the market takes no more offers. */
final readonly class OnListingChanged
{
    public function __construct(private Deal $deal) {}

    public function handle(RecordedEvent $event): void
    {
        $status = (string) $event->payload['status'];

        if (! in_array('status', $event->payload['fields'], true) || ! in_array($status, ['sold', 'withdrawn', 'off_market', 'draft'], true)) {
            return;
        }

        $round = Round::query()->where('listing_id', (int) $event->payload['listing_id'])->whereIn('status', ['open', 'agreed'])->first();
        $round === null || $this->deal->stop($round, null, $status === 'sold' ? 'The home is sold.' : 'The home is off the market.');
    }
}
