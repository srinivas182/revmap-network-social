<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Platform\Events\RecordedEvent;

/** The form goes at once. An open application is taken back, and what the agent has is wiped with it. */
final readonly class OnAccountErased
{
    public function __construct(private Desk $desk) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        $this->desk->forget($id);

        foreach (Application::query()->where('user_id', $id)->whereNull('wiped_at')->get() as $one) {
            $one->isOpen() && $one->update(['status' => 'withdrawn', 'decided_at' => now()]);
            $this->desk->wipe($one);
        }
    }
}
