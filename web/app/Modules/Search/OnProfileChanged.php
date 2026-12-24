<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Cards show the agent's photo and the agency's colours, so their homes are read again. */
final class OnProfileChanged
{
    public function handle(RecordedEvent $event): void
    {
        [$column, $id] = isset($event->payload['agency_id']) ? ['agency_id', $event->payload['agency_id']] : ['agent_id', $event->payload['user_id']];

        // Read from the listings' own numbers, because a person hidden until now is not on any card yet.
        DB::table('listings')->where($column, $id)->orderBy('id')->pluck('id')->chunk(200)->each(fn ($ids) => RefreshHomes::dispatch(array_values($ids->all()))->afterCommit());
    }
}
