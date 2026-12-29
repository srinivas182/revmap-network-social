<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Nothing says any more what this person wanted to read. The documents of a home stay with the home. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        DB::table('home_paper_asks')->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
