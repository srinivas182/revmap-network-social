<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;

/** Tells the owner or the guest of a trip what happened. */
final readonly class TripNews
{
    public function __construct(private Notifier $notifier) {}

    /** @param list<string> $lines */
    public function toOwner(StayTrip $trip, string $what, string $title, array $lines): void
    {
        $this->notifier->tell($trip->stay->user, new Alert(AlertKind::Stay, "stay-trip.{$trip->id}.{$what}", $title, $lines[0], '/host/guests', new Letter($title, $title, $trip->stay->user->firstName(), $lines, button: 'Open my guests', link: url('/host/guests'), key: 'stays.trips')));
    }

    /** @param list<string> $lines */
    public function toGuest(StayTrip $trip, string $what, string $title, array $lines): void
    {
        $link = '/trips/'.($trip->extends_id ?? $trip->id);
        $this->notifier->tell($trip->guest, new Alert(AlertKind::Stay, "stay-trip.{$trip->id}.{$what}.guest", $title, $lines[0], $link, new Letter($title, $title, $trip->guest->firstName(), $lines, button: 'Open my trip', link: url($link), key: 'stays.trips')));
    }
}
