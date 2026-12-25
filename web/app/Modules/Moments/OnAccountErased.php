<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        Moment::query()->where('user_id', (int) $event->payload['user_id'])->delete();
        DB::table('moment_choices')->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
