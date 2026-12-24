<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Events\RecordedEvent;

/** They left without paying, so the place is free again. */
final class OnDropped
{
    public function handle(RecordedEvent $event): void
    {
        if ($event->payload['kind'] === 'advert') {
            Advert::query()->whereKey($event->payload['subjects'])->where('status', 'unpaid')->update(['held_until' => null]);
        }
    }
}
