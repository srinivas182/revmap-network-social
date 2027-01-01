<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Events\RecordedEvent;

final readonly class OnAccountErased
{
    public function __construct(private Desk $desk) {}

    public function handle(RecordedEvent $event): void
    {
        StayTrip::query()->where('guest_id', (int) $event->payload['user_id'])->delete();
        Stay::query()->where('user_id', (int) $event->payload['user_id'])->get()->each($this->desk->remove(...));
    }
}
