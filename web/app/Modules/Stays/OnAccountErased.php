<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Events\RecordedEvent;

final readonly class OnAccountErased
{
    public function __construct(private Desk $desk) {}

    public function handle(RecordedEvent $event): void
    {
        StayQuestion::query()->where('user_id', (int) $event->payload['user_id'])->whereNull('answered_at')->delete();
        // An answer on the page stays, without the name of who asked.
        StayQuestion::query()->where('user_id', (int) $event->payload['user_id'])->update(['name' => 'Somebody', 'user_id' => null]);
        StayTrip::query()->where('guest_id', (int) $event->payload['user_id'])->delete();
        Stay::query()->where('user_id', (int) $event->payload['user_id'])->get()->each($this->desk->remove(...));
    }
}
