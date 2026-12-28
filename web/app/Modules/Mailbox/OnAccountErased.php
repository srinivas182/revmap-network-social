<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** Their own mailbox goes. What they sent stays with the people who got it, without a name. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        DB::table('mail_boxes')->where('user_id', $id)->delete();
        Mail::query()->where('from_id', $id)->update(['from_id' => null]);
    }
}
