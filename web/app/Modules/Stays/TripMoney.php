<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** What a guest still pays by card after the booking, and what goes back. The money is only ever in the owner's own account. */
final readonly class TripMoney
{
    public function __construct(private OwnerStripe $stripe, private TripNews $news) {}

    /** Cents that the guest can still pay by card, or 0. */
    public function rest(StayTrip $trip): int
    {
        return $trip->status !== 'confirmed' || $trip->total === null || $trip->stay->pays === 'arrival' || ! $this->stripe->isReady($trip->stay->user_id) ? 0 : max(0, $trip->total * 100 - $this->kept($trip));
    }

    /** Cents that a guest paid too much by card, after the days changed. */
    public function over(StayTrip $trip): int
    {
        return $trip->status !== 'confirmed' || $trip->total === null ? 0 : max(0, $this->kept($trip) - $trip->total * 100);
    }

    /** The page of Stripe for the rest. A page that is still open is closed first, so nobody pays twice. */
    public function page(StayTrip $trip): string
    {
        foreach (Payment::query()->where(['stay_trip_id' => $trip->id, 'status' => 'open'])->get() as $one) {
            if ($this->settle($one) === 'open' && ! $this->stripe->close($trip, $one->session)) {
                throw ValidationException::withMessages(['pay' => 'A payment page is still open. Please try again in a minute.']);
            }

            Payment::query()->whereKey($one->id)->where('status', 'open')->delete();
        }

        $cents = $this->rest($trip->refresh());

        if ($cents < 100) {
            throw ValidationException::withMessages(['pay' => 'There is nothing left to pay here.']);
        }

        $key = DB::table('stay_trip_payments')->max('id') + 1;
        $session = $this->stripe->open($trip, $cents, "stay-rest-{$trip->id}-{$key}-".now()->getTimestamp(), url("/trips/{$trip->id}"));
        Payment::query()->create(['stay_trip_id' => $trip->id, 'session' => $session['id'], 'cents' => $cents, 'status' => 'open']);

        return $session['url'];
    }

    /** @return 'paid'|'open'|'gone' */
    public function settle(Payment $payment): string
    {
        $trip = $payment->trip->loadMissing(['stay.user', 'guest']);

        try {
            $now = $this->stripe->ask($trip, $payment->session);
        } catch (Throwable $problem) {
            report($problem);

            return 'open';
        }

        if ($now['state'] === 'gone') {
            Payment::query()->whereKey($payment->id)->where('status', 'open')->delete();
        }

        $now['state'] === 'paid' && DB::transaction(function () use ($payment, $trip, $now): void {
            if (Payment::query()->whereKey($payment->id)->where('status', 'open')->update(['status' => 'paid', 'cents' => $now['cents'], 'updated_at' => now()]) !== 1) {
                return;
            }

            $sum = (int) Payment::query()->where(['stay_trip_id' => $trip->id, 'status' => 'paid'])->sum('cents');
            StayTrip::query()->whereKey($trip->id)->update(['paid' => $sum]);
            $this->news->toOwner($trip, "rest.{$payment->id}", "{$trip->guest->firstName()} paid ".Fees::money($now['cents']), ["{$trip->stay->name()}, {$trip->days()}.", 'It went to your own Stripe account.']);
        });

        return $now['state'];
    }

    /** Cents that were paid by card and did not go back yet. */
    public function kept(StayTrip $trip): int
    {
        return (int) Payment::query()->where(['stay_trip_id' => $trip->id, 'status' => 'paid'])->sum(DB::raw('cents - back'));
    }

    /** What the owner's rule gives back after a guest cancelled. Null when the owner wrote an own rule. */
    public function byRule(StayTrip $trip, ?CarbonImmutable $on = null): ?int
    {
        $days = (int) ($on ?? $trip->decided_at ?? now())->setTimezone('Australia/Sydney')->startOfDay()->diffInDays(CarbonImmutable::parse($trip->arrive->toDateString(), 'Australia/Sydney'), false);
        $least = ['flexible' => 1, 'week' => 7, 'fortnight' => 14][$trip->stay->cancel] ?? null;

        return match (true) {
            $trip->ended_by_owner => $this->kept($trip),
            $trip->status === 'confirmed' => $this->over($trip),
            // Who did not come gets nothing back, unless the owner wrote an own rule.
            $trip->stay->cancel === 'none' => 0,
            $least === null => null,
            default => $days >= $least ? $this->kept($trip) : 0,
        };
    }

    /** Sends money back through Stripe, the last payment first. */
    public function giveBack(StayTrip $trip, int $cents): void
    {
        DB::transaction(function () use ($trip, $cents): void {
            $payments = Payment::query()->where(['stay_trip_id' => $trip->id, 'status' => 'paid'])->orderByDesc('id')->lockForUpdate()->get();

            if ($cents < 1 || $cents > $payments->sum(fn (Payment $one): int => $one->cents - $one->back)) {
                throw ValidationException::withMessages(['cents' => 'That is more than your guest paid by card.']);
            }

            $left = $cents;

            foreach ($payments as $one) {
                $part = min($left, $one->cents - $one->back);

                if ($part < 1) {
                    continue;
                }

                try {
                    $this->stripe->refund($trip, $one, $part);
                } catch (Throwable $problem) {
                    report($problem);

                    // What went back before this one is real, so it is kept.
                    if ($left === $cents) {
                        throw ValidationException::withMessages(['cents' => 'Stripe did not send it. Is there enough money in your Stripe account? Try again, or do it there.']);
                    }

                    break;
                }

                $one->update(['back' => $one->back + $part]);
                $left -= $part;
            }

            $sent = $cents - $left;
            $this->news->toGuest($trip, 'back.'.$payments->sum('back'), "{$trip->stay->user->firstName()} gave back ".Fees::money($sent), ["{$trip->stay->name()}, {$trip->days()}.", 'It goes to the card that you paid with. Your bank shows it in 5 to 10 days.']);
        });
    }
}
