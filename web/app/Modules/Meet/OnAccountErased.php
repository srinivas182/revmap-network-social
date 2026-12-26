<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        DB::table('meet_links')->where('user_id', (int) $event->payload['user_id'])->delete();
        Room::query()->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
