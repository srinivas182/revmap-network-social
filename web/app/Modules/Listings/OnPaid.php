<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Platform\Events\RecordedEvent;

/** A package was paid for, so the home goes live. */
final class OnPaid
{
    public function __construct(private readonly Listings $listings) {}

    public function handle(RecordedEvent $event): void
    {
        if ($event->payload['kind'] !== 'listing') {
            return;
        }

        $by = User::query()->whereKey($event->payload['by'])->first();

        foreach ($event->payload['lines'] as $line) {
            $home = Listing::query()->whereKey($line['subject'])->lockForUpdate()->first();
            $home === null || $this->listings->publish($home, (string) $line['product'], (bool) $line['early'], $by);
        }
    }
}
