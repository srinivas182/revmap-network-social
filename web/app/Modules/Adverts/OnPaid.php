<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Modules\Billing\Contracts\Till;
use App\Platform\Events\RecordedEvent;

/** Paid: now a person at SRE looks at it. */
final class OnPaid
{
    public function __construct(private readonly Till $till, private readonly Desk $desk) {}

    public function handle(RecordedEvent $event): void
    {
        if ($event->payload['kind'] !== 'advert') {
            return;
        }

        foreach ($event->payload['lines'] as $line) {
            $advert = Advert::query()->whereKey($line['subject'])->lockForUpdate()->first();

            if ($advert === null || $advert->status !== 'unpaid') {
                continue;
            }

            Room::lock($advert->postcode, $advert->spot);

            // The payment came after the place was given to somebody else.
            if ($advert->held_until?->isPast() !== false && Room::isFull($advert->postcode, $advert->spot, $advert->starts_on, $advert->ends_on, $advert->id)) {
                $advert->update(['status' => 'refused', 'reason' => 'The last place was taken before your payment arrived.']);
                $this->till->giveBack('advert', $advert->id, 'The last place was taken before your payment arrived.');
                $this->desk->tell($advert, 'The last place was just taken', 'Your payment arrived after the place was gone. All your money is on its way back.', 'Choose another spot');

                continue;
            }

            // The same words that SRE read before go on without a new check.
            $isSame = $advert->renews_of !== null && Advert::query()->whereKey($advert->renews_of)->where('status', 'live')->exists();
            $advert->update(['status' => $isSame ? 'live' : 'waiting', 'held_until' => null, 'paid' => $line['amount'] ?? null]);
        }
    }
}
