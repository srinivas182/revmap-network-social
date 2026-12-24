<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Events\RecordedEvent;

/** A home was published, sold or taken down here. Soldly hears it soon after. */
final class OnHomeChanged
{
    public function handle(RecordedEvent $event): void
    {
        foreach (SoldlyAccount::query()->where('state', 'ok')->whereIn('connection_id', Connection::query()->select('id')->where('agency_id', $event->payload['agency_id'] ?? 0))->pluck('connection_id') as $id) {
            ReportToSoldly::dispatch($id)->delay(20);
        }
    }
}
