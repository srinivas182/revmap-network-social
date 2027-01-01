<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** The guests of an owner: who says that they booked, who comes, and what they need to get in. */
final class GuestsController
{
    public function __construct(private readonly Desk $desk, private readonly Trips $trips, private readonly OwnerStripe $stripe, private readonly TripMoney $money) {}

    public function index(#[CurrentUser] User $user, Request $request, Reviews $reviews): Response
    {
        $back = $request->query('stripe') !== null && $this->stripe->look($user->id);
        $stays = Stay::query()->where('user_id', $user->id)->whereNotNull('title')->orderBy('title')->get();
        $trips = StayTrip::query()->with(['stay.photos', 'guest'])->whereIn('stay_id', $stays->modelKeys())->whereIn('status', ['asked', 'confirmed', 'cancelled', 'missed'])->where(fn ($one) => $one->whereNull('extends_id')->orWhere('status', 'asked'))->where('leave', '>=', Nights::today()->subDays(400)->toDateString())->orderBy('arrive')->limit(500)->get();

        $wrote = array_flip(Review::query()->where('side', 'owner')->whereIn('stay_trip_id', $trips->modelKeys())->pluck('stay_trip_id')->all());

        return Inertia::render('stays/guests', [
            'reviews' => Review::open()->with(['trip.guest', 'trip.stay'])->whereIn('stay_id', $stays->modelKeys())->orderByDesc('shown_at')->limit(50)->get()->map(fn (Review $one): array => ['id' => $one->id, 'name' => $one->trip->guest->firstName(), 'stay' => $one->trip->stay->name(), 'stars' => $one->stars, 'words' => $one->words, 'answer' => $one->answer])->values(),
            'today' => Nights::today()->toDateString(),
            'trips' => $trips->map(fn (StayTrip $one): array => ['id' => $one->id, 'stay' => $one->stay->name(), 'photo' => $one->stay->photos->first()?->url('s'), 'guest' => $one->status === 'asked' ? $one->guest->firstName() : $one->guest->name, 'arrive' => $one->arrive->toDateString(), 'leave' => $one->leave->toDateString(), 'nights' => $one->nights(), 'guests' => $one->guests, 'total' => $one->total, 'paid' => $one->paid, 'isLonger' => $one->extends_id !== null, 'endedByOwner' => $one->ended_by_owner, 'kept' => $one->paid === null ? 0 : $this->money->kept($one), 'byRule' => $one->paid !== null && $one->status !== 'asked' ? $this->money->byRule($one) : null, 'over' => $one->paid === null ? 0 : $this->money->over($one), 'problem' => StayTrip::WRONG[$one->problem] ?? null, 'early' => $one->early_at, 'late' => $one->late_at, 'mayMiss' => $one->status === 'confirmed' && $one->there_at === null && $one->arrive->lessThan(Nights::today()) && $one->leave->addDays(3)->greaterThanOrEqualTo(Nights::today()), 'status' => $one->status, 'thread' => $one->thread_id, 'mayRate' => $reviews->isOpen($one) && ! isset($wrote[$one->id]), 'stars' => $one->status === 'asked' ? $reviews->guest($one->guest_id) : null])->values(),
            'wishes' => Wish::query()->with(['trip.stay.photos', 'trip.guest'])->where('status', 'asked')->whereIn('stay_trip_id', $trips->modelKeys())->orderBy('id')->get()->map(fn (Wish $one): array => ['id' => $one->id, 'guest' => $one->trip->guest->firstName(), 'stay' => $one->trip->stay->name(), 'photo' => $one->trip->stay->photos->first()?->url('s'), 'kind' => $one->kind, 'what' => $one->what(), 'price' => $one->price(), 'now' => $one->trip->days()])->values(),
            'stays' => $stays->map(fn (Stay $one): array => ['id' => $one->id, 'name' => $one->name(), 'guide' => [...['way' => '', 'door' => '', 'wifi' => '', 'tips' => '', 'out' => ''], ...($one->guide ?? [])]])->values(),
            'stripe' => $back ? 'ready' : $this->stripe->state($user->id),
        ]);
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['yes' => ['required', 'boolean'], 'words' => ['required_if:yes,false', 'nullable', 'string', 'min:5', 'max:300']], ['words.*' => 'Tell your guest why, in a few words.']);
        $trip = $this->mine($user, $id);
        $input['yes'] ? $this->trips->confirm($trip) : $this->trips->refuse($trip, (string) $input['words']);

        return back()->with('message', $input['yes'] ? ($trip->extends_id === null ? 'Confirmed. The nights are closed, and you can write to each other.' : 'Done. The stay is longer now.') : 'Your guest hears it from us.');
    }

    /** The guest reads why. What they paid by card goes back at once. */
    public function cancel(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['words' => ['required', 'string', 'min:5', 'max:300']], ['words.*' => 'Tell your guest why, in a few words.']);
        $trip = $this->mine($user, $id);
        abort_if($trip->status !== 'confirmed' || $trip->leave->lessThan(Nights::today()), 409, 'This stay is over.');
        $this->trips->cancel($trip, $user, $input['words']);
        $kept = $this->money->kept($trip->refresh());

        if ($kept === 0) {
            return back()->with('message', 'Cancelled. Your guest hears it, and the nights are open again.');
        }

        try {
            $this->money->giveBack($trip, $kept);
        } catch (ValidationException) {
            return back()->with(['message' => 'Cancelled, but Stripe did not send the money back. Press “Give money back” under Before.', 'tone' => 'bad']);
        }

        return back()->with('message', 'Cancelled. '.Fees::money($kept).' goes back to your guest.');
    }

    /** After a stay was cancelled. The rule of the owner gives the number, and the owner may give more. */
    public function back(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['dollars' => ['required', 'numeric', 'min:1', 'max:200000', 'decimal:0,2']], ['dollars.*' => 'Type how much goes back.']);
        $trip = $this->mine($user, $id);
        abort_unless(in_array($trip->status, ['cancelled', 'missed'], true) || $this->money->over($trip) > 0, 409);
        $cents = (int) round((float) $input['dollars'] * 100);

        try {
            $this->money->giveBack($trip, $cents);
        } catch (ValidationException $problem) {
            throw ValidationException::withMessages(['dollars' => $problem->getMessage()]);
        }

        return back()->with('message', Fees::money($cents).' goes back to your guest.');
    }

    /** What a guest needs to get there and get in. */
    public function guide(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $text = ['nullable', 'string', 'max:1500'];
        $input = $request->validate(['way' => $text, 'door' => $text, 'wifi' => ['nullable', 'string', 'max:200'], 'tips' => $text, 'out' => $text]);
        $this->desk->mine($user, $id)->update(['guide' => array_filter($input, filled(...))]);

        return back()->with('message', 'Saved. Guests with a confirmed stay see it.');
    }

    public function stripe(#[CurrentUser] User $user): AnyResponse
    {
        abort_unless($this->stripe->isOn(), 404);

        return Inertia::location($this->stripe->connect($user));
    }

    private function mine(User $user, int $id): StayTrip
    {
        return StayTrip::query()->with(['stay.user', 'guest'])->whereHas('stay', fn ($stay) => $stay->where('user_id', $user->id))->findOrFail($id);
    }
}
