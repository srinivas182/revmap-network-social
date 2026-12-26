<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Platform\Events\RecordedEvent;

/** The book of someone who worked alone goes with them. The people of an agency stay with the agency. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $user = (int) $event->payload['user_id'];
        Contact::query()->where('user_id', $user)->toBase()->delete();
        Contact::query()->where('agent_id', $user)->toBase()->update(['agent_id' => null]);
    }
}
