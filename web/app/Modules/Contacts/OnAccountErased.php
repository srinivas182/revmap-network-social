<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Platform\Events\RecordedEvent;

/** Their own book goes with them. What they shared stays with the agency, without who added it. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $user = (int) $event->payload['user_id'];
        Contact::query()->where('user_id', $user)->whereNull('agency_id')->toBase()->delete();
        Contact::query()->where('user_id', $user)->toBase()->update(['user_id' => null]);
    }
}
