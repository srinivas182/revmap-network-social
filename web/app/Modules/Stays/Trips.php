<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * From "I booked this" to the last day. The booking itself is made and paid on the owner's side.
 * With the yes of the owner the nights close, the address opens, and both can write to each other.
 */
final readonly class Trips
{
    public function __construct(private Conversations $talks, private Notifier $notifier, private Nights $nights, private OwnerStripe $stripe) {}

    /** The guest says that they booked. */
    public function ask(User $guest, Stay $stay, Trip $trip, string $status = 'asked'): StayTrip
    {
        $this->check($guest, $stay, $trip);

        return DB::transaction(function () use ($guest, $stay, $trip, $status): StayTrip {
            Stay::query()->whereKey($stay->id)->lockForUpdate()->value('id');
            $same = StayTrip::query()->where(['stay_id' => $stay->id, 'guest_id' => $guest->id, 'arrive' => $trip->arrive?->toDateString(), 'leave' => $trip->leave?->toDateString()])->whereIn('status', ['asked', 'confirmed'])->first();

            if ($same !== null) {
                return $same;
            }

            $one = StayTrip::query()->create(['stay_id' => $stay->id, 'guest_id' => $guest->id, 'arrive' => $trip->arrive?->toDateString(), 'leave' => $trip->leave?->toDateString(), 'guests' => $trip->guests, 'total' => Price::whole($stay, $trip->nights())['total'] ?? null, 'status' => $status, 'terms' => Terms::now('guest')['version']]);
            $status === 'asked' && $this->toOwner($one, 'asked', "Did {$guest->firstName()} book {$stay->name()}?", ["{$guest->firstName()} says: I booked {$one->days()}, for {$one->guests} ".($one->guests === 1 ? 'guest' : 'guests').'.', 'Look at your own bookings, and say yes or no. Say yes only when it is paid as you asked.']);

            return $one;
        });
    }

    public function confirm(StayTrip $trip, ?int $paid = null): void
    {
        DB::transaction(function () use ($trip, $paid): void {
            $one = StayTrip::query()->with(['stay.user', 'guest'])->whereIn('status', ['asked', 'paying'])->lockForUpdate()->find($trip->id);

            if ($one === null) {
                return;
            }

            $stay = Stay::query()->lockForUpdate()->findOrFail($one->stay_id);
            $other = StayTrip::query()->where(['stay_id' => $stay->id, 'status' => 'confirmed'])->whereKeyNot($one->id)->where('arrive', '<', $one->leave->toDateString())->where('leave', '>', $one->arrive->toDateString())->exists();

            // Money that came in is a booking, and then the owner must know. Without money the owner cannot say yes twice.
            if ($other && $paid === null) {
                throw ValidationException::withMessages(['trip' => 'You confirmed another guest for some of these nights.']);
            }

            Block::query()->where('trip_id', $one->id)->delete();
            Block::query()->create(['stay_id' => $stay->id, 'trip_id' => $one->id, 'starts' => $one->arrive->toDateString(), 'ends' => $one->leave->toDateString()]);
            $thread = $this->talks->room($one->id, "{$stay->name()}, {$one->days()}", $one->guest, $one->stay->user, "Hello {$one->guest->firstName()}, your stay is confirmed. Do you have a question? Write to me here.", $this->ends($one->leave));
            $one->update(['status' => 'confirmed', 'decided_at' => now(), 'thread_id' => $thread, 'paid' => $paid]);
            $this->toGuest($one, 'confirmed', 'You are booked', ["{$stay->name()}, {$one->days()}.", 'The address and the way there are with your trip. You can write to '.$one->stay->user->firstName().' now.'], 'Open my trip');
            $paid === null || $this->toOwner($one, 'paid', "{$one->guest->firstName()} booked and paid", ["{$one->days()}, {$one->guests} ".($one->guests === 1 ? 'guest' : 'guests').'. '.Fees::money($paid).' went to your own Stripe account.', $other ? 'Look at this soon: another guest has some of the same nights.' : 'The nights are closed by themselves.']);
        });
    }

    public function refuse(StayTrip $trip, string $words): void
    {
        $isDone = StayTrip::query()->whereKey($trip->id)->where('status', 'asked')->update(['status' => 'refused', 'words' => $words, 'decided_at' => now(), 'updated_at' => now()]) === 1;
        $isDone && $this->toGuest($trip->refresh(), 'refused', "{$trip->stay->user->firstName()} does not find your booking", ["{$trip->stay->name()}, {$trip->days()}.", "{$trip->stay->user->firstName()} says: {$words}", 'You booked and paid? Speak with the owner on the page where you booked, and keep the proof that you paid.'], 'Open my trip');
    }

    /** One of them ends it. What goes back is between them, by the rule of the owner. */
    public function cancel(StayTrip $trip, User $by): void
    {
        DB::transaction(function () use ($trip, $by): void {
            $one = StayTrip::query()->with(['stay.user', 'guest'])->whereIn('status', ['asked', 'confirmed'])->lockForUpdate()->find($trip->id);

            if ($one === null) {
                return;
            }

            $wasSure = $one->status === 'confirmed';
            Block::query()->where('trip_id', $one->id)->delete();
            $one->update(['status' => 'cancelled', 'decided_at' => now()]);
            $one->thread_id === null || $this->talks->endRoom($one->thread_id, CarbonImmutable::now()->addDays(14));
            $isGuest = $by->id === $one->guest_id;
            $words = ["{$one->stay->name()}, {$one->days()}.", 'Speak with each other about the money. The rule was: '.($one->stay->cancel === 'own' ? $one->stay->cancel_words : (Lists::CANCEL[$one->stay->cancel] ?? 'ask the owner')).'.'];

            if ($isGuest) {
                $wasSure && $this->toOwner($one, 'cancelled', "{$one->guest->firstName()} does not come", [...$words, 'The nights are open again here.']);
            } else {
                $this->toGuest($one, 'cancelled', "{$by->firstName()} cancelled your stay", $words, 'Open my trip');
            }
        });
    }

    /**
     * Asks Stripe, and confirms or lets go. Also every few minutes for guests who never came back to us.
     *
     * @return 'paid'|'open'|'gone'
     */
    public function settle(StayTrip $trip): string
    {
        try {
            $now = $this->stripe->check($trip);
        } catch (Throwable $problem) {
            report($problem);

            return 'open';
        }

        $now['state'] === 'paid' && $this->confirm($trip, $now['cents']);
        $now['state'] === 'gone' && StayTrip::query()->whereKey($trip->id)->where('status', 'paying')->delete();

        return $now['state'];
    }

    /** A guest who starts again: the page that is still open is closed first, so nobody pays twice. */
    public function clear(User $guest, Stay $stay): void
    {
        foreach (StayTrip::query()->with(['stay.user', 'guest'])->where(['guest_id' => $guest->id, 'stay_id' => $stay->id, 'status' => 'paying'])->get() as $one) {
            if ($one->session === null || ($this->settle($one) === 'open' && $this->stripe->close($one))) {
                StayTrip::query()->whereKey($one->id)->where('status', 'paying')->delete();
            }
        }
    }

    /** Every hour: asks an owner again who did not answer, and sends the way there on the day before. */
    public function look(): int
    {
        $asked = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'asked')->whereNull('asked_again_at')->where('created_at', '<', now()->subDay())->limit(500)->get();

        foreach ($asked as $one) {
            $one->update(['asked_again_at' => now()]);
            $this->toOwner($one, 'again', "{$one->guest->firstName()} waits for your answer", ["Did {$one->guest->firstName()} book {$one->stay->name()}, {$one->days()}?", 'It takes one press.']);
        }

        $near = now('Australia/Sydney')->hour < 9 ? collect() : StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->whereNull('told_way_at')->where('arrive', Nights::today()->addDay()->toDateString())->limit(500)->get();

        foreach ($near as $one) {
            $one->update(['told_way_at' => now()]);
            $this->toGuest($one, 'way', 'Tomorrow you arrive', ["{$one->stay->name()}, from {$one->stay->arrive}.", 'The address, the way in and the wifi are with your trip.'], 'Open my trip');
        }

        return $asked->count() + $near->count();
    }

    private function check(User $guest, Stay $stay, Trip $trip): void
    {
        $why = match (true) {
            $trip->arrive === null || $trip->leave === null => 'Choose the days first.',
            $stay->user_id === $guest->id => 'This is your own home.',
            $trip->guests > (int) $stay->guests => "There is room for {$stay->guests}.",
            ! $this->nights->isFree($stay, $trip->arrive, $trip->leave) => 'Some of these nights are taken. Did you book them? Then write to the owner on the page where you booked.',
            StayTrip::query()->where('guest_id', $guest->id)->where('status', 'asked')->count() >= 10 => 'Ten of your trips wait for an answer. Please wait for those first.',
            default => null,
        };

        if ($why !== null) {
            throw ValidationException::withMessages(['trip' => $why]);
        }
    }

    private function ends(CarbonImmutable $leave): CarbonImmutable
    {
        return CarbonImmutable::parse($leave->toDateString(), 'Australia/Perth')->endOfDay()->addDays(StayTrip::CHAT_AFTER);
    }

    /** @param list<string> $lines */
    private function toOwner(StayTrip $trip, string $what, string $title, array $lines): void
    {
        $this->notifier->tell($trip->stay->user, new Alert(AlertKind::Stay, "stay-trip.{$trip->id}.{$what}", $title, $lines[0], '/host/guests', new Letter($title, $title, $trip->stay->user->firstName(), $lines, button: 'Open my guests', link: url('/host/guests'), key: 'stays.trips')));
    }

    /** @param list<string> $lines */
    private function toGuest(StayTrip $trip, string $what, string $title, array $lines, string $button): void
    {
        $link = "/trips/{$trip->id}";
        $this->notifier->tell($trip->guest, new Alert(AlertKind::Stay, "stay-trip.{$trip->id}.{$what}.guest", $title, $lines[0], $link, new Letter($title, $title, $trip->guest->firstName(), $lines, button: $button, link: url($link), key: 'stays.trips')));
    }
}
