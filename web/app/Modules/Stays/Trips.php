<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * From the booking to the last day. Who pays by card pays the owner's own account and is booked at once. Who pays at the
 * property waits for the yes of the owner, and the nights are kept until then. With the yes the address and the chat open.
 */
final readonly class Trips
{
    /** Hours that an owner has to answer, and bookings of one guest that may wait at one time. */
    public const ANSWER = 24;

    private const MOST_WAITING = 3;

    /** Hours without an answer to a problem, before SRE looks at it. */
    private const PROBLEM = 12;

    public function __construct(private Conversations $talks, private TripNews $news, private Nights $nights, private OwnerStripe $stripe, private TripMoney $money, private Wishes $wishes) {}

    /** A booking that waits for the owner, or for the payment. The nights are kept for it. */
    public function ask(User $guest, Stay $stay, Trip $trip, string $status = 'asked'): StayTrip
    {
        return DB::transaction(function () use ($guest, $stay, $trip, $status): StayTrip {
            Stay::query()->whereKey($stay->id)->lockForUpdate()->value('id');
            $same = StayTrip::query()->where(['stay_id' => $stay->id, 'guest_id' => $guest->id, 'arrive' => $trip->arrive?->toDateString(), 'leave' => $trip->leave?->toDateString()])->whereIn('status', ['asked', 'confirmed'])->first();

            // Waited for a yes, and pays by card now: then it is booked at once.
            if ($same !== null && $status === 'paying') {
                if ($same->status === 'confirmed') {
                    throw ValidationException::withMessages(['trip' => 'You have booked these days already. Look in My trips.']);
                }

                $same->delete();
                $same = null;
            }

            if ($same !== null) {
                return $same;
            }

            $this->check($guest, $stay, $trip);
            $price = Price::whole($stay, $trip->nights());

            $one = StayTrip::query()->create(['stay_id' => $stay->id, 'guest_id' => $guest->id, 'arrive' => $trip->arrive?->toDateString(), 'leave' => $trip->leave?->toDateString(), 'guests' => $trip->guests, 'total' => $price === null ? null : $price['total'] - ($status === 'paying' ? $price['off'] : 0), 'status' => $status, 'terms' => Terms::now('guest')['version']]);
            Block::query()->create(['stay_id' => $stay->id, 'trip_id' => $one->id, 'starts' => $one->arrive->toDateString(), 'ends' => $one->leave->toDateString()]);

            if ($status === 'asked') {
                $who = "{$one->days()}, {$one->guests} ".($one->guests === 1 ? 'guest' : 'guests').'.';
                $this->news->toOwner($one, 'asked', "{$guest->firstName()} wants to book {$stay->name()}", [$who.($one->total === null ? ' You tell the price in the chat.' : ' '.Fees::money($one->total * 100).', paid at the property.'), 'Say yes or no in '.self::ANSWER.' hours. We keep the nights until then.']);
                $this->news->toGuest($one, 'asked', "{$stay->user->firstName()} has your booking", ["{$stay->name()}, {$who}", 'You get an answer in '.self::ANSWER.' hours. We keep the nights for you until then. You have paid nothing.']);
            }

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

            if ($one->extends_id !== null) {
                $this->lengthen($one);

                return;
            }

            $other = StayTrip::query()->where(['stay_id' => $stay->id, 'status' => 'confirmed'])->whereKeyNot($one->id)->where('arrive', '<', $one->leave->toDateString())->where('leave', '>', $one->arrive->toDateString())->exists();

            // Money that came in is a booking, and then the owner must know. Without money the owner cannot say yes twice.
            if ($other && $paid === null) {
                throw ValidationException::withMessages(['trip' => 'You said yes to another guest for some of these nights.']);
            }

            Block::query()->where('trip_id', $one->id)->delete();
            Block::query()->create(['stay_id' => $stay->id, 'trip_id' => $one->id, 'starts' => $one->arrive->toDateString(), 'ends' => $one->leave->toDateString()]);
            $thread = $this->talks->room($one->id, "{$stay->name()}, {$one->days()}", $one->guest, $one->stay->user, "Hello {$one->guest->firstName()}, your stay is confirmed. Do you have a question? Write to me here.", $this->ends($one->leave));
            $one->update(['status' => 'confirmed', 'decided_at' => now(), 'thread_id' => $thread, 'paid' => $paid]);
            $paid === null || $one->session === null || Payment::query()->create(['stay_trip_id' => $one->id, 'session' => $one->session, 'cents' => $paid, 'status' => 'paid']);
            $this->news->toGuest($one, 'confirmed', 'You are booked', ["{$stay->name()}, {$one->days()}.", 'The address and the way there are with your trip. You can write to '.$one->stay->user->firstName().' now.']);
            $paid === null || $this->news->toOwner($one, 'paid', "{$one->guest->firstName()} booked and paid", ["{$one->days()}, {$one->guests} ".($one->guests === 1 ? 'guest' : 'guests').'. '.Fees::money($paid).' went to your own Stripe account.', $other ? 'Look at this soon: another guest has some of the same nights.' : 'The nights are closed by themselves.']);
        });
    }

    /** The owner says no, or did not answer in time. */
    public function refuse(StayTrip $trip, ?string $words): void
    {
        DB::transaction(function () use ($trip, $words): void {
            if (StayTrip::query()->whereKey($trip->id)->where('status', 'asked')->update(['status' => 'refused', 'words' => $words, 'decided_at' => now(), 'updated_at' => now()]) !== 1) {
                return;
            }

            Block::query()->where('trip_id', $trip->id)->delete();
            $host = $trip->stay->user->firstName();
            $this->news->toGuest($trip->refresh(), 'refused', match (true) {
                $words === null => "{$host} did not answer in time",
                $trip->extends_id !== null => "{$host} cannot let you stay longer",
                default => "{$host} cannot take you on these days",
            }, array_values(array_filter(["{$trip->stay->name()}, {$trip->days()}.", $words === null ? null : "{$host} says: {$words}", $trip->extends_id !== null ? "Your stay is as before. You leave on {$trip->arrive->format('D j M')}, by {$trip->stay->leave}." : 'You paid nothing. Try other days, or look at other homes.'])));
        });
    }

    /** One of them ends it. The owner says why. The money is a step of its own, in TripMoney. */
    public function cancel(StayTrip $trip, User $by, ?string $why = null): void
    {
        DB::transaction(function () use ($trip, $by, $why): void {
            $one = StayTrip::query()->with(['stay.user', 'guest'])->whereIn('status', ['asked', 'confirmed'])->lockForUpdate()->find($trip->id);

            if ($one === null) {
                return;
            }

            $wasSure = $one->status === 'confirmed';
            $isGuest = $by->id === $one->guest_id;

            // Every open question ends with the stay.
            Wish::query()->where(['stay_trip_id' => $one->id, 'status' => 'asked'])->update(['status' => 'gone', 'updated_at' => now()]);
            foreach ([$one->id, ...StayTrip::query()->where(['extends_id' => $one->id, 'status' => 'asked'])->pluck('id')->all()] as $id) {
                Block::query()->where('trip_id', $id)->delete();
                StayTrip::query()->whereKey($id)->update(['status' => 'cancelled', 'decided_at' => now(), 'updated_at' => now(), 'words' => $why, 'ended_by_owner' => ! $isGuest]);
            }

            $one->refresh();
            $one->thread_id === null || $this->talks->endRoom($one->thread_id, CarbonImmutable::now()->addDays(14));
            $where = "{$one->stay->name()}, {$one->days()}.";

            if (! $isGuest) {
                $this->news->toGuest($one, 'cancelled', "{$by->firstName()} cancelled your stay", array_values(array_filter([$where, $why === null ? null : "{$by->firstName()} says: {$why}", $one->paid === null ? 'You paid nothing by card.' : 'What you paid by card goes back to your card.'])));

                return;
            }

            if ($wasSure) {
                $back = $this->money->byRule($one);
                $money = match (true) {
                    $one->paid === null => 'Nothing was paid by card.',
                    $back === null => 'Look at your own rule, and give the money back with one press.',
                    $back === 0 => 'By your rule nothing goes back.',
                    default => 'By your rule '.Fees::money($back).' goes back. Send it with one press.',
                };
                $this->news->toOwner($one, 'cancelled', "{$one->guest->firstName()} does not come", [$where, $money, 'The nights are open again.']);
            }
        });
    }

    /** How long this guest could stay without a break: the day on which the next guest comes, or 28 days more. */
    public function mostLeave(StayTrip $trip): CarbonImmutable
    {
        $taken = array_flip($this->nights->taken($trip->stay, $trip->leave, 28));
        $day = $trip->leave;

        for ($more = 0; $more < 28 && ! isset($taken[$day->toDateString()]); $more++) {
            $day = $day->addDay();
        }

        return $day;
    }

    /** Dollars for more nights: the price of the long stay less the price of the short one. Null when the owner tells the price. */
    public function extra(StayTrip $trip, CarbonImmutable $leave): ?int
    {
        $now = Price::whole($trip->stay, $trip->nights());
        $then = Price::whole($trip->stay, (int) $trip->arrive->diffInDays($leave));

        return $now === null || $then === null ? null : max(0, $then['total'] - $now['total']);
    }

    /** The guest wants to stay longer. The new nights are kept until the owner answers. */
    public function askLonger(StayTrip $trip, CarbonImmutable $leave): void
    {
        DB::transaction(function () use ($trip, $leave): void {
            Stay::query()->whereKey($trip->stay_id)->lockForUpdate()->value('id');
            $one = StayTrip::query()->with(['stay.user', 'guest'])->lockForUpdate()->findOrFail($trip->id);
            $extra = $this->extra($one, $leave);
            $why = match (true) {
                $one->status !== 'confirmed' || $one->leave->lessThan(Nights::today()) => 'This stay is over.',
                $leave->lessThanOrEqualTo($one->leave) => 'Choose a later day.',
                StayTrip::query()->where(['extends_id' => $one->id, 'status' => 'asked'])->exists() => 'You asked already. Please wait for the answer.',
                Wish::query()->where(['stay_trip_id' => $one->id, 'kind' => 'dates', 'status' => 'asked'])->exists() => 'You asked for other days. Please wait for that answer first.',
                $leave->greaterThan($this->mostLeave($one)) => 'Somebody else has these nights now. Choose an earlier day.',
                $extra === null => 'The owner tells you the price for so many nights. Please write in the chat.',
                default => null,
            };

            if ($why !== null) {
                throw ValidationException::withMessages(['leave' => $why]);
            }

            $more = StayTrip::query()->create(['stay_id' => $one->stay_id, 'guest_id' => $one->guest_id, 'extends_id' => $one->id, 'arrive' => $one->leave->toDateString(), 'leave' => $leave->toDateString(), 'guests' => $one->guests, 'total' => $extra, 'status' => 'asked', 'terms' => $one->terms]);
            Block::query()->create(['stay_id' => $one->stay_id, 'trip_id' => $more->id, 'starts' => $one->leave->toDateString(), 'ends' => $leave->toDateString()]);
            $this->news->toOwner($more->load(['stay.user', 'guest']), 'longer', "{$one->guest->firstName()} wants to stay longer", ["{$one->stay->name()}, until {$leave->format('D j M')} and not {$one->leave->format('D j M')}. ".Fees::money((int) $extra * 100).' more.', 'The nights are free. Say yes or no with one press.']);
        });
    }

    /** Something is wrong while the guest is there. */
    public function wrong(StayTrip $trip, string $why, string $words): void
    {
        $trip->update(['problem' => $why, 'problem_at' => now(), 'problem_told_at' => null]);
        $this->news->toOwner($trip, 'wrong.'.now()->getTimestamp(), "{$trip->guest->firstName()} needs you now", [StayTrip::WRONG[$why].". {$words}", "{$trip->stay->name()}. Write to your guest at once. After ".self::PROBLEM.' hours without “It is solved” a person at SRE looks at it.']);
    }

    public function solved(StayTrip $trip): void
    {
        if ($trip->problem === null) {
            return;
        }

        $trip->update(['problem' => null, 'problem_at' => null]);
        $this->news->toGuest($trip, 'solved.'.now()->getTimestamp(), "{$trip->stay->user->firstName()} says it is solved", ["{$trip->stay->name()}.", 'Is it not? Then press “Something is wrong” with your trip once more.']);
    }

    /** The guest did not come. The rule of the owner says what happens with the money, and the nights that are left are free. */
    public function missed(StayTrip $trip): void
    {
        DB::transaction(function () use ($trip): void {
            $one = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->lockForUpdate()->findOrFail($trip->id);
            $today = Nights::today();
            abort_if($one->there_at !== null || ! $one->arrive->lessThan($today) || $one->leave->addDays(3)->lessThan($today), 409, 'You can say this from the day after they should arrive.');
            Wish::query()->where(['stay_trip_id' => $one->id, 'status' => 'asked'])->update(['status' => 'gone', 'updated_at' => now()]);

            foreach ([$one->id, ...StayTrip::query()->where(['extends_id' => $one->id, 'status' => 'asked'])->pluck('id')->all()] as $id) {
                Block::query()->where('trip_id', $id)->delete();
            }

            StayTrip::query()->where(['extends_id' => $one->id, 'status' => 'asked'])->update(['status' => 'cancelled']);
            Block::query()->create(['stay_id' => $one->stay_id, 'trip_id' => $one->id, 'starts' => $one->arrive->toDateString(), 'ends' => $one->leave->min($today)->toDateString()]);
            $one->update(['status' => 'missed', 'decided_at' => now(), 'problem' => null]);
            $host = $one->stay->user->firstName();
            $this->news->toGuest($one, 'missed', "{$host} says that you did not come", ["{$one->stay->name()}, {$one->days()}.", $one->paid === null ? 'You paid nothing by card.' : 'The rule that you agreed to says what happens with your money.', 'Were you there? Open your trip, and press “I was there”.']);
        });
    }

    /** The guest says the owner is wrong. The stay counts again, so both can write a review, and a person at SRE looks at it. */
    public function there(StayTrip $trip): void
    {
        DB::transaction(function () use ($trip): void {
            $one = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'missed')->lockForUpdate()->findOrFail($trip->id);
            abort_if($one->leave->addDays(14)->lessThan(Nights::today()), 409, 'This stay is too long ago.');
            $one->update(['status' => 'confirmed', 'there_at' => now()]);
            $from = $one->arrive->max(Nights::today());
            $from->lessThan($one->leave) && $this->nights->isFree($one->stay, $from, $one->leave) && Block::query()->where('trip_id', $one->id)->update(['ends' => $one->leave->toDateString()]);
            Report::query()->create(['stay_id' => $one->stay_id, 'user_id' => $one->guest_id, 'why' => 'other', 'words' => "The owner says that {$one->guest->firstName()} did not come, {$one->days()}. The guest says: I was there."]);
            $this->news->toOwner($one, 'there', "{$one->guest->firstName()} says: I was there", ["{$one->stay->name()}, {$one->days()}.", 'A person at SRE looks at it, and may ask both of you.']);
        });
    }

    /** Messages that come by themselves between the booking and the last day. */
    private function remind(): int
    {
        $today = Nights::today();
        $hour = now('Australia/Sydney')->hour;
        $count = 0;
        $sure = fn () => StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->limit(500);

        // After a deposit: what is left, a week before.
        foreach ($hour < 9 ? [] : $sure()->whereNull('told_rest_at')->whereNotNull('paid')->whereBetween('arrive', [$today->addDay()->toDateString(), $today->addDays(7)->toDateString()])->get() as $one) {
            $one->update(['told_rest_at' => now()]);
            $rest = $this->money->rest($one);

            if ($rest > 0) {
                $this->news->toGuest($one, 'rest', Fees::money($rest).' left to pay', ["{$one->stay->name()}, {$one->days()}.", 'Pay it by card with your trip now, or at the property.']);
                $count++;
            }
        }

        // The evening before the last day.
        foreach ($hour < 17 ? [] : $sure()->whereNull('told_out_at')->where('leave', $today->addDay()->toDateString())->get() as $one) {
            $one->update(['told_out_at' => now()]);
            $isMore = $this->mostLeave($one)->greaterThan($one->leave);
            $this->news->toGuest($one, 'out', 'Tomorrow you leave', ["{$one->stay->name()}, by ".($one->late_at ?? $one->stay->leave).'.', filled($one->stay->guide['out'] ?? null) ? 'What to do before you go stands with your trip.' : 'Take everything with you, and close the windows.', ...($isMore ? ['The next night is free. You can still ask to stay longer.'] : [])]);
            $count++;
        }

        // Something is wrong, and nobody solved it.
        foreach ($sure()->whereNotNull('problem')->whereNull('problem_told_at')->where('problem_at', '<', now()->subHours(self::PROBLEM))->get() as $one) {
            $one->update(['problem_told_at' => now()]);
            Report::query()->create(['stay_id' => $one->stay_id, 'user_id' => $one->guest_id, 'why' => 'other', 'words' => "{$one->guest->firstName()} is there and waits since ".self::PROBLEM.' hours: '.(StayTrip::WRONG[$one->problem] ?? 'something is wrong').'.']);
            $count++;
        }

        return $count;
    }

    /** The owner said yes: the trip gets the nights and the price of the question. */
    private function lengthen(StayTrip $more): void
    {
        $trip = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->lockForUpdate()->find($more->extends_id);

        if ($trip === null || ! $trip->leave->isSameDay($more->arrive)) {
            throw ValidationException::withMessages(['trip' => 'The stay of this guest has changed. Please say no, and let them ask again.']);
        }

        Block::query()->where('trip_id', $more->id)->delete();
        Block::query()->where('trip_id', $trip->id)->update(['ends' => $more->leave->toDateString()]);
        $trip->update(['leave' => $more->leave->toDateString(), 'total' => $trip->total === null ? null : $trip->total + (int) $more->total]);
        $more->update(['status' => 'joined', 'decided_at' => now()]);
        $trip->thread_id === null || $this->talks->endRoom($trip->thread_id, $this->ends($trip->leave));
        $extra = Fees::money((int) $more->total * 100);
        $this->news->toGuest($trip, "longer.{$more->id}", 'You can stay longer', ["{$trip->stay->name()}, until {$trip->leave->format('D j M')}, {$trip->stay->leave}.", $this->money->rest($trip) > 0 ? "{$extra} more. Pay it by card with your trip, or at the property." : "{$extra} more, paid at the property."]);
    }

    /**
     * Asks Stripe, and confirms or lets go. Also every few minutes for guests who never came back to us.
     *
     * @return 'paid'|'open'|'gone'
     */
    public function settle(StayTrip $trip): string
    {
        try {
            $now = $this->stripe->ask($trip, (string) $trip->session);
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
            if ($one->session === null || ($this->settle($one) === 'open' && $this->stripe->close($one, $one->session))) {
                StayTrip::query()->whereKey($one->id)->where('status', 'paying')->delete();
            }
        }
    }

    /** Every few minutes: lets go what nobody answered, asks an owner again after half the time, and sends the way there on the day before. */
    public function look(): int
    {
        foreach (Payment::query()->with(['trip.stay.user', 'trip.guest'])->where('status', 'open')->where('created_at', '<', now()->subMinutes(3))->limit(200)->get() as $one) {
            $this->money->settle($one);
        }

        foreach (StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'asked')->where(fn ($late) => $late->where('created_at', '<', now()->subHours(self::ANSWER))->orWhere('arrive', '<', Nights::today()->toDateString()))->limit(500)->get() as $one) {
            $this->refuse($one, null);
        }

        $asked = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'asked')->whereNull('asked_again_at')->where('created_at', '<', now()->subHours(intdiv(self::ANSWER, 2)))->limit(500)->get();

        foreach ($asked as $one) {
            $one->update(['asked_again_at' => now()]);
            $this->news->toOwner($one, 'again', "{$one->guest->firstName()} waits for your answer", ["{$one->stay->name()}, {$one->days()}.", 'Say yes or no with one press. After '.self::ANSWER.' hours the nights are free again.']);
        }

        $near = now('Australia/Sydney')->hour < 9 ? collect() : StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->whereNull('told_way_at')->where('arrive', Nights::today()->addDay()->toDateString())->limit(500)->get();

        foreach ($near as $one) {
            $one->update(['told_way_at' => now()]);
            $this->news->toGuest($one, 'way', 'Tomorrow you arrive', ["{$one->stay->name()}, from ".($one->early_at ?? $one->stay->arrive).'.', 'The address, the way in and the wifi are with your trip.']);
        }

        return $asked->count() + $near->count() + $this->remind() + $this->wishes->look();
    }

    private function check(User $guest, Stay $stay, Trip $trip): void
    {
        $why = match (true) {
            $trip->arrive === null || $trip->leave === null => 'Choose the days first.',
            $stay->user_id === $guest->id => 'This is your own home.',
            $trip->guests > (int) $stay->guests => "There is room for {$stay->guests}.",
            ! $this->nights->isFree($stay, $trip->arrive, $trip->leave) => 'Some of these nights are taken. Please choose other days.',
            StayTrip::query()->where('guest_id', $guest->id)->where('status', 'asked')->count() >= self::MOST_WAITING => 'Three of your bookings wait for an answer. Please wait for those first.',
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
}
