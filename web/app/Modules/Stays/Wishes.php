<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Early, late, or on other days: the guest sees the price and asks, and only a yes of the owner changes the trip. */
final readonly class Wishes
{
    public function __construct(private TripNews $news, private TripMoney $money) {}

    /** What is in the way of other days, or null. */
    public function whyNot(StayTrip $trip, Trip $days): ?string
    {
        return match (true) {
            $trip->arrive->lessThanOrEqualTo(Nights::today()) => 'Your stay has started. Use “Stay longer”, or write to the owner.',
            $days->arrive === null || $days->leave === null || $days->arrive->lessThan(Nights::today()) => 'Choose the days first.',
            $days->arrive->isSameDay($trip->arrive) && $days->leave->isSameDay($trip->leave) => 'These are your days now.',
            $days->nights() < $trip->stay->min_nights => "The owner lets it for {$trip->stay->min_nights} nights or more.",
            $this->isTaken($trip, $days) => 'Some of these nights are taken. Please choose other days.',
            $this->extra($trip, $days) === null => 'The owner tells you the price for so many nights. Please write in the chat.',
            default => null,
        };
    }

    /** Dollars that the new days cost more, or less. */
    public function extra(StayTrip $trip, Trip $days): ?int
    {
        $now = Price::whole($trip->stay, $trip->nights());
        $then = Price::whole($trip->stay, $days->nights());

        return $now === null || $then === null ? null : $then['total'] - $now['total'];
    }

    /** @param 'early'|'late'|'dates' $kind */
    public function ask(StayTrip $trip, string $kind, ?Trip $days = null): Wish
    {
        return DB::transaction(function () use ($trip, $kind, $days): Wish {
            Stay::query()->whereKey($trip->stay_id)->lockForUpdate()->value('id');
            $one = StayTrip::query()->with(['stay.user', 'guest'])->lockForUpdate()->findOrFail($trip->id);
            $why = match (true) {
                $one->status !== 'confirmed' || $one->leave->lessThan(Nights::today()) => 'This stay is over.',
                Wish::query()->where(['stay_trip_id' => $one->id, 'kind' => $kind, 'status' => 'asked'])->exists() => 'You asked already. Please wait for the answer.',
                $kind === 'early' => $one->stay->early_price === null || $one->early_at !== null || $one->arrive->lessThan(Nights::today()) ? 'You cannot ask for this now.' : null,
                $kind === 'late' => $one->stay->late_price === null || $one->late_at !== null ? 'You cannot ask for this now.' : null,
                StayTrip::query()->where(['extends_id' => $one->id, 'status' => 'asked'])->exists() => 'You asked to stay longer. Please wait for that answer first.',
                $days === null => 'Choose the days first.',
                default => $this->whyNot($one, $days),
            };

            if ($why !== null) {
                throw ValidationException::withMessages(['wish' => $why]);
            }

            $extra = match ($kind) {
                'early' => $one->stay->early_price, 'late' => $one->stay->late_price, default => $days === null ? 0 : $this->extra($one, $days)
            };
            $wish = Wish::query()->create(['stay_trip_id' => $one->id, 'kind' => $kind, 'arrive' => $kind === 'dates' ? $days?->arrive?->toDateString() : null, 'leave' => $kind === 'dates' ? $days?->leave?->toDateString() : null, 'extra' => (int) $extra, 'status' => 'asked']);

            // Nobody else gets the new nights while the owner thinks about it. The old ones stay too.
            if ($kind === 'dates') {
                Block::query()->create(['stay_id' => $one->stay_id, 'trip_id' => $one->id, 'starts' => $days?->arrive?->toDateString(), 'ends' => $days?->leave?->toDateString()]);
            }

            $wish->setRelation('trip', $one);
            $this->news->toOwner($one, "wish.{$wish->id}", "{$one->guest->firstName()} asks: {$wish->what()}", ["{$one->stay->name()}, {$one->days()}. ".ucfirst($wish->price()).'.', 'Say yes or no. With a no everything stays as it is.']);

            return $wish;
        });
    }

    public function yes(Wish $wish): StayTrip
    {
        return DB::transaction(function () use ($wish): StayTrip {
            $one = Wish::query()->where('status', 'asked')->lockForUpdate()->findOrFail($wish->id);
            $trip = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->lockForUpdate()->findOrFail($one->stay_trip_id);
            $one->setRelation('trip', $trip);
            $total = ['total' => $trip->total === null ? null : max(0, $trip->total + $one->extra)];
            $what = $one->what();

            if ($one->kind === 'dates' && $one->arrive !== null && $one->leave !== null) {
                $trip->update([...$total, 'arrive' => $one->arrive->toDateString(), 'leave' => $one->leave->toDateString(), 'told_way_at' => null, 'told_rest_at' => null]);
                $this->closeOnly($trip);
            } else {
                $trip->update([...$total, ...($one->kind === 'early' ? ['early_at' => $trip->stay->early_from] : ['late_at' => $trip->stay->late_until])]);
            }

            $one->update(['status' => 'yes']);
            $this->news->toGuest($trip, "wish.{$one->id}", "{$trip->stay->user->firstName()} says yes", [ucfirst($what).', at '.$trip->stay->name().'. '.ucfirst($one->price()).'.', $this->money->rest($trip) > 0 ? 'Pay what is left by card with your trip, or at the property.' : 'Everything new stands with your trip.']);

            return $trip;
        });
    }

    /** No from the owner, or nobody answered in time, or the guest took it back. */
    public function no(Wish $wish, ?string $words, string $status = 'no', bool $isTold = true): void
    {
        DB::transaction(function () use ($wish, $words, $status, $isTold): void {
            if (Wish::query()->whereKey($wish->id)->where('status', 'asked')->update(['status' => $status, 'words' => $words, 'updated_at' => now()]) !== 1) {
                return;
            }

            $trip = StayTrip::query()->with(['stay.user', 'guest'])->findOrFail($wish->stay_trip_id);
            $wish->setRelation('trip', $trip);
            $wish->kind === 'dates' && $trip->status === 'confirmed' && $this->closeOnly($trip);
            $host = $trip->stay->user->firstName();
            $isTold && $this->news->toGuest($trip, "wish.{$wish->id}", $status === 'no' ? "{$host} says no this time" : "{$host} did not answer in time", array_values(array_filter(["You asked: {$wish->what()}.", $words === null ? null : "{$host} says: {$words}", "Your stay is as before, {$trip->days()}."])));
        });
    }

    /** A question that is too old, or whose day is here. */
    public function look(): int
    {
        $old = Wish::query()->with('trip')->where('status', 'asked')->where('created_at', '<', now()->subHours(Trips::ANSWER))->limit(500)->get();
        $old->each(fn (Wish $one) => $this->no($one, null, 'gone'));

        return $old->count();
    }

    /** Exactly the nights of this trip are taken for it, and no others. */
    private function closeOnly(StayTrip $trip): void
    {
        Block::query()->where('trip_id', $trip->id)->delete();
        Block::query()->create(['stay_id' => $trip->stay_id, 'trip_id' => $trip->id, 'starts' => $trip->arrive->toDateString(), 'ends' => $trip->leave->toDateString()]);
    }

    private function isTaken(StayTrip $trip, Trip $days): bool
    {
        return Block::query()->where('stay_id', $trip->stay_id)->where(fn ($one) => $one->whereNull('trip_id')->orWhere('trip_id', '<>', $trip->id))
            ->where('starts', '<', $days->leave?->toDateString())->where('ends', '>', $days->arrive?->toDateString())->exists();
    }
}
