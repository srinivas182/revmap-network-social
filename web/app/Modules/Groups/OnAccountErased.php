<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Platform\Events\RecordedEvent;

/** Their name leaves the group. What they shared for it stays with the group, without who it was. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        Person::query()->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
