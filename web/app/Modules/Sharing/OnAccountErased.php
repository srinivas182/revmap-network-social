<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $user = (int) $event->payload['user_id'];
        DB::table('share_devices')->where('user_id', $user)->delete();
        DB::table('share_steps')->where('user_id', $user)->update(['user_id' => null]);
    }
}
