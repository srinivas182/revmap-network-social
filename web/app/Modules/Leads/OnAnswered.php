<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** An answer in the inbox is an answer to the lead. */
final class OnAnswered
{
    public function handle(RecordedEvent $event): void
    {
        $lead = $event->payload['lead_id'] === null ? null : Lead::query()->whereKey($event->payload['lead_id'])->first();

        if ($lead === null) {
            return;
        }

        $lead->answered();

        // A lively chat is one line here, not forty.
        DB::table('lead_events')->where('lead_id', $lead->id)->orderByDesc('id')->value('kind') === 'chat' || $lead->note('chat', null, $event->payload['user_id']);
    }
}
