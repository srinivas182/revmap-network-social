<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Events\RecordedEvent;

/** Visits that are still to come are cancelled, so no agent waits at the door. Past ones lose the name. */
final readonly class OnAccountErased
{
    public function __construct(private Visits $visits, private OpenTimes $times) {}

    public function handle(RecordedEvent $event): void
    {
        $mine = fn () => Booking::query()->where('person_id', (int) $event->payload['user_id'])->whereNull('cleared_at');

        foreach ($mine()->where('status', '<>', 'cancelled')->where('starts_at', '>', now())->get() as $one) {
            $home = $this->times->home($one->listing_id);
            $home === null || $this->visits->cancel($one, $home, true, null);
        }

        $mine()->update(['name' => 'Removed', 'email' => null, 'phone' => null, 'person_id' => null, 'reason' => null, 'cleared_at' => now()]);
    }
}
