<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Their own campaigns stop with them. Who said no to them stays a no, as a mark without a name. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        foreach (['campaign_switches', 'campaign_names', 'campaign_friends', 'campaign_moves'] as $table) {
            DB::table($table)->where('user_id', (int) $event->payload['user_id'])->delete();
        }
    }
}
