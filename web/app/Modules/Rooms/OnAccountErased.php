<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Their words go with them. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        Line::query()->where('user_id', $id)->delete();
        DB::table('room_people')->where('user_id', $id)->delete();
    }
}
