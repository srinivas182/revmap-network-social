<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Platform\Events\RecordedEvent;

/** The record keeps the number of the buyer, and not who it was. */
final readonly class OnAccountErased
{
    public function __construct(private Deal $deal) {}

    public function handle(RecordedEvent $event): void
    {
        foreach (Offer::query()->with(['round', 'versions'])->where('user_id', (int) $event->payload['user_id'])->get() as $offer) {
            $user = $offer->user;
            $user !== null && $offer->stands() && ! in_array($offer->round->status, ['done', 'stopped'], true) && $this->deal->takeBack($offer, $user);
            $offer->id_files === null || $this->deal->dropId($offer);
            $offer->update(['person' => null, 'details' => null, 'legal' => null]);
        }
    }
}
