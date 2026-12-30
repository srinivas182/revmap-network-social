<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\Signatures;
use App\Platform\Features\Features;
use Illuminate\Support\Str;

/** The emails and texts about visits. Each one that changes a time carries the calendar entry. */
final class Post
{
    public function __construct(private readonly Messenger $messenger, private readonly Features $features, private readonly Notifier $notifier, private readonly Signatures $signatures) {}

    public function booked(Booking $booking, VisitHome $home): void
    {
        $this->visitor($booking, "Your visit: {$home->address}", 'Your visit is booked', [$this->when($booking, $home), $home->address, "With {$home->host}.", ...$this->how($booking)], $home, note: 'It is in this email for your calendar too.');
    }

    public function asked(Booking $booking, VisitHome $home): void
    {
        $this->visitor($booking, "We asked for your visit: {$home->address}", 'We asked for your visit', [$this->when($booking, $home), $home->address, "{$home->host} still has to say yes. We email you then."], $home, false);
        $this->agent($booking, $home, "{$booking->name} asks to see {$home->fullAddress}", $booking->by_video ? "{$booking->name} wants a video visit" : "{$booking->name} wants to visit", [$this->when($booking, $home), $home->fullAddress, implode(', ', array_filter([$booking->phone, $booking->email]))], 'Say yes or no');
    }

    public function moved(Booking $booking, VisitHome $home): void
    {
        $this->visitor($booking, "New time for your visit: {$home->address}", 'Your visit has a new time', ["Now: {$this->when($booking, $home)}", $home->address, ...$this->how($booking), 'If this does not suit you, choose another time or cancel.'], $home, note: 'Your calendar changes with this email.');
    }

    public function cancelled(Booking $booking, VisitHome $home, bool $byVisitor): void
    {
        $byVisitor ? $this->agent($booking, $home, "{$booking->name} cancelled a visit", "{$booking->name} is not coming", [$this->when($booking, $home), $home->fullAddress], 'See your visits')
            : $this->visitor($booking, "Cancelled: your visit to {$home->address}", 'Your visit is cancelled', array_values(array_filter([$this->when($booking, $home), $home->address, $booking->reason])), $home, note: 'Your calendar changes with this email.');
    }

    public function movedByVisitor(Booking $booking, VisitHome $home): void
    {
        $booking->is_private && $this->agent($booking, $home, "{$booking->name} asks for another time", "{$booking->name} asks for another time", [$this->when($booking, $home), $home->fullAddress], 'Say yes or no');
    }

    public function reminder(Booking $booking, VisitHome $home): void
    {
        $this->visitor($booking, 'Tomorrow or today: your visit to '.$home->address, 'Your visit is soon', [$this->when($booking, $home), $home->address, "With {$home->host}.", ...$this->how($booking), 'Cannot come? Please say so with one press.'], $home, false);
    }

    public function text(Booking $booking, VisitHome $home): bool
    {
        if ($booking->phone === null || ! $this->messenger->canText() || ! $this->features->enabled('inspections.texts')) {
            return false;
        }

        $this->messenger->text($booking->phone, "Your visit today at {$booking->starts_at->setTimezone($home->zone)->format('g:i a')}: {$home->address}. Change or cancel: {$booking->link()}");

        return true;
    }

    /** The agent wrote or approved these words. */
    public function thanks(Booking $booking, VisitHome $home, string $subject, string $words, User $agent): void
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R\s*\R/', $words) ?: [])));
        $this->messenger->email((string) $booking->email, new Letter($subject, $subject, Str::before($booking->name, ' '), ($card = $this->signatures->of($agent->id)) === null ? [...$lines, $agent->name] : $lines, button: 'Tell us what you think', link: $booking->link().'#after', note: "You visited {$home->address} and said {$home->host} may write to you.", replyTo: $agent->email, signature: $card, key: 'visits.after'));
    }

    /** At the door. The visitor keeps the papers of the home, and the agent sees the name on the phone. */
    public function arrived(Booking $booking, VisitHome $home, bool $isMember): void
    {
        if ($booking->email !== null && $booking->agreed !== null && $this->messenger->canEmail()) {
            $this->messenger->email($booking->email, new Letter("You are checked in: {$home->address}", 'Thank you for coming', Str::before($booking->name, ' '), array_values(array_filter([$home->address, "Price: {$home->price}", "Your agent is {$home->host}.", 'After your visit, press the button and say what you think. It takes a few seconds.', $isMember ? null : 'Want to save this home and hear of new ones? Join free: '.url('/join?role=buyer')])), button: 'Photos, floor plan and my answer', link: $booking->link(), key: 'visits.here'));
        }

        $agent = $home->agentId === null ? null : User::query()->whereKey($home->agentId)->first();
        // In the bell, and by email or on the phone as the agent chose for visits.
        $agent === null || $this->notifier->tell($agent, new Alert(AlertKind::Visit, "here.{$booking->id}", "{$booking->name} is at {$home->address}", 'Checked in at the door.', $booking->lead_id === null ? '/inspections' : "/leads/{$booking->lead_id}"));
    }

    /** Once a week, until they stop it or the home is gone. */
    public function news(Booking $booking, VisitHome $home, ?string $next): void
    {
        $lines = array_values(array_filter(["It is still for {$this->offer($home)}.", "Price now: {$home->price}", $next === null ? null : "Next open home: {$next}", "Questions? Ask {$home->host}."]));
        $this->messenger->email((string) $booking->email, new Letter("Still open: {$home->address}", 'The home you visited', Str::before($booking->name, ' '), $lines, button: 'See the home', link: url($home->link), note: "You visited this home. Once a week you hear what is new, until it is {$this->end($home)}. Stop it here: {$booking->link()}#news", key: 'visits.week'));
    }

    private function offer(VisitHome $home): string
    {
        return $home->isRental ? 'rent' : 'sale';
    }

    private function end(VisitHome $home): string
    {
        return $home->isRental ? 'leased' : 'sold';
    }

    public function followUp(User $agent, int $people): void
    {
        $words = $people === 1 ? '1 visitor' : "{$people} visitors";
        $this->notifier->tell($agent, new Alert(AlertKind::Visit, 'thanks.'.now('Australia/Melbourne')->toDateString(), "Thank {$words} today", 'The words are ready.', '/inspections/follow-up', new Letter("Thank {$words} today", "{$words} to thank", $agent->firstName(), ['The words are ready. Read them, change what you like, and send.'], button: 'Send the thank-you', link: url('/inspections/follow-up'), key: 'visits.thank')));
    }

    public function heard(Booking $booking, VisitHome $home, string $words): void
    {
        $this->agent($booking, $home, "{$booking->name} answered after the visit", "What {$booking->name} thinks", [$home->fullAddress, $words], 'Open the lead', $booking->lead_id === null ? '/inspections' : "/leads/{$booking->lead_id}");
    }

    /** @return list<string> */
    private function how(Booking $booking): array
    {
        return ($room = $booking->room()) === null ? [] : ["By video. Open this link at the time, on a phone or a computer: {$room}"];
    }

    private function when(Booking $booking, VisitHome $home): string
    {
        return Booking::when($booking->starts_at, $booking->ends_at, $home->zone);
    }

    /** @param list<string> $lines */
    private function visitor(Booking $booking, string $subject, string $title, array $lines, VisitHome $home, bool $entry = true, ?string $note = null): void
    {
        if ($booking->email !== null && $booking->agreed !== null && $this->messenger->canEmail()) {
            $this->messenger->email($booking->email, new Letter($subject, $title, Str::before($booking->name, ' '), $lines, button: $booking->status === 'cancelled' ? 'See the home' : 'Change or cancel', link: $booking->status === 'cancelled' ? url($home->link) : $booking->link(), note: $note, calendar: $entry ? Ics::invite($booking, $home) : null, key: 'visits.booked'));
        }
    }

    /** @param list<string> $lines */
    private function agent(Booking $booking, VisitHome $home, string $subject, string $title, array $lines, string $button, string $link = '/inspections'): void
    {
        $user = $home->agentId === null ? null : User::query()->whereKey($home->agentId)->first();

        // The same booking can be moved more than once, so the time is part of the key.
        $user === null || $this->notifier->tell($user, new Alert(AlertKind::Visit, "visit.{$booking->id}.".substr(md5($subject.$booking->starts_at->timestamp.implode('', $lines)), 0, 12), $subject, $lines[0] ?? null, $link, new Letter($subject, $title, $user->firstName(), $lines, button: $button, link: url($link), replyTo: $booking->email, key: 'visits.agent'), "{$subject}. ".url($link)));
    }
}
