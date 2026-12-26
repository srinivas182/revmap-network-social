<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Listings\Contracts\VisitHome;
use App\Platform\Support\CalendarFile;

/** Calendar entries that Google, Outlook and Apple all read. The same number each time, so a change moves the entry and never adds a second. */
final class Ics
{
    /** @return array{text: string, method: string} one entry for an email */
    public static function invite(Booking $booking, VisitHome $home): array
    {
        $method = $booking->status === 'cancelled' ? 'CANCEL' : 'REQUEST';
        $host = 'mailto:'.config('mail.from.address');

        return ['method' => $method, 'text' => CalendarFile::file($method, [CalendarFile::event("visit-{$booking->id}", $booking->starts_at, $booking->ends_at, 'Visit: '.$home->address, $booking->room() ?? $home->address, "With {$home->host}. Change or cancel: {$booking->link()}", $booking->sequence, $method === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED', [
            "ORGANIZER;CN=Social Real Estate:{$host}", "ATTENDEE;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:{$booking->email}",
        ])])];
    }
}
