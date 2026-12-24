<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Events\RecordedEvent;

/** The amount on the card of a home comes from the rewards, never from a form. */
final class OnBonus
{
    public function __construct(private readonly Listings $listings) {}

    public function handle(RecordedEvent $event): void
    {
        $home = Listing::query()->whereKey($event->payload['listing_id'])->lockForUpdate()->first();
        $bonus = (int) $event->payload['dollars'] ?: null;
        $home === null || $home->bonus === $bonus || $this->listings->save($home, ['bonus' => $bonus], null, 'rewards');
    }
}
