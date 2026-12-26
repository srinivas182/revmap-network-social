<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Platform\Events\RecordedEvent;

/** What they wrote stays, because others relied on it, but not who wrote it. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        Review::query()->where('person_id', $id)->update(['person_id' => null, 'name' => 'A former member', 'suburb' => null]);
        Ask::query()->where('person_id', $id)->orWhere('agent_id', $id)->delete();
        Review::query()->where('agent_id', $id)->delete();
        Complaint::query()->where('user_id', $id)->update(['user_id' => null, 'words' => null]);
    }
}
