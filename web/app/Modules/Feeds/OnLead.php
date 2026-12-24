<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\AgencyListings;
use App\Platform\Events\RecordedEvent;

/** A question about a home from Soldly also goes into Soldly, so the agency has it in both places. */
final class OnLead
{
    public function __construct(private readonly AgencyListings $homes) {}

    public function handle(RecordedEvent $event): void
    {
        if ($event->payload['kind'] !== 'home' || $event->payload['subject_id'] === null) {
            return;
        }

        $origin = $this->homes->origin((int) $event->payload['subject_id']);
        $connection = $origin === null || ! str_starts_with($origin['source'], 'feed:') ? null : (int) substr($origin['source'], 5);

        if ($connection !== null && SoldlyAccount::query()->whereKey($connection)->where('state', '!=', 'ended')->exists()) {
            LeadToSoldly::dispatch($connection, (int) $event->payload['lead_id'], $origin['externalId']);
        }
    }
}
