<?php

declare(strict_types=1);

namespace App\Modules\Social;

use App\Platform\Events\RecordedEvent;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        SocialPost::query()->where('user_id', (int) $event->payload['user_id'])->delete();
        Account::query()->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
