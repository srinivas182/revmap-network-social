<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Platform\Events\RecordedEvent;

final class OnListingChanged
{
    public function __construct(private readonly Indexer $indexer) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['listing_id'];

        if ($this->indexer->refresh($id)) {
            MatchSearches::dispatch($id)->afterCommit();
        }
    }
}
