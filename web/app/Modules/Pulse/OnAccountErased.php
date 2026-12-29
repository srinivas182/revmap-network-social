<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** What this person looked at is nobody's business any more. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        DB::table('home_pulses')->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
