<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        foreach (['push_lines', 'alerts', 'alert_choices'] as $table) {
            DB::table($table)->where('user_id', (int) $event->payload['user_id'])->delete();
        }
    }
}
