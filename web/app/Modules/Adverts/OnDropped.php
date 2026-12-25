<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Events\RecordedEvent;

/** They left without paying, or the card said no to the next months, so the place is free again. */
final readonly class OnDropped
{
    public function __construct(private Renewals $renewals) {}

    public function handle(RecordedEvent $event): void
    {
        if ($event->payload['kind'] !== 'advert') {
            return;
        }

        $dropped = Advert::query()->whereKey($event->payload['subjects'])->where('status', 'unpaid');
        (clone $dropped)->whereNull('renews_of')->update(['held_until' => null]);
        $next = (clone $dropped)->whereNotNull('renews_of')->orderBy('id')->get();
        $next->isEmpty() || $this->renewals->failed($next);
    }
}
