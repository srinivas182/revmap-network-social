<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Platform\Events\RecordedEvent;

/** Bank details go at once. Payments and tax papers stay, because tax law asks us to keep them. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        Profile::query()->where('user_id', (int) $event->payload['user_id'])->delete();
    }
}
