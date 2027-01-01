<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** The guests of an owner: who says that they booked, who comes, and what they need to get in. */
final class GuestsController
{
    public function __construct(private readonly Desk $desk, private readonly Trips $trips, private readonly OwnerStripe $stripe) {}

    public function index(#[CurrentUser] User $user, Request $request, Reviews $reviews): Response
    {
        $back = $request->query('stripe') !== null && $this->stripe->look($user->id);
        $stays = Stay::query()->where('user_id', $user->id)->whereNotNull('title')->orderBy('title')->get();
        $trips = StayTrip::query()->with(['stay.photos', 'guest'])->whereIn('stay_id', $stays->modelKeys())->whereIn('status', ['asked', 'confirmed', 'cancelled'])->where('leave', '>=', Nights::today()->subDays(400)->toDateString())->orderBy('arrive')->limit(500)->get();

        $wrote = array_flip(Review::query()->where('side', 'owner')->whereIn('stay_trip_id', $trips->modelKeys())->pluck('stay_trip_id')->all());

        return Inertia::render('stays/guests', [
            'reviews' => Review::open()->with(['trip.guest', 'trip.stay'])->whereIn('stay_id', $stays->modelKeys())->orderByDesc('shown_at')->limit(50)->get()->map(fn (Review $one): array => ['id' => $one->id, 'name' => $one->trip->guest->firstName(), 'stay' => $one->trip->stay->name(), 'stars' => $one->stars, 'words' => $one->words, 'answer' => $one->answer])->values(),
            'today' => Nights::today()->toDateString(),
            'trips' => $trips->map(fn (StayTrip $one): array => ['id' => $one->id, 'stay' => $one->stay->name(), 'photo' => $one->stay->photos->first()?->url('s'), 'guest' => $one->status === 'asked' ? $one->guest->firstName() : $one->guest->name, 'arrive' => $one->arrive->toDateString(), 'leave' => $one->leave->toDateString(), 'nights' => $one->nights(), 'guests' => $one->guests, 'total' => $one->total, 'paid' => $one->paid, 'status' => $one->status, 'thread' => $one->thread_id, 'mayRate' => $reviews->isOpen($one) && ! isset($wrote[$one->id]), 'stars' => $one->status === 'asked' ? $reviews->guest($one->guest_id) : null])->values(),
            'stays' => $stays->map(fn (Stay $one): array => ['id' => $one->id, 'name' => $one->name(), 'guide' => [...['way' => '', 'door' => '', 'wifi' => '', 'tips' => ''], ...($one->guide ?? [])]])->values(),
            'stripe' => $this->stripe->isOn() ? ($back || $this->stripe->isReady($user->id) ? 'ready' : 'open') : null,
        ]);
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['yes' => ['required', 'boolean'], 'words' => ['required_if:yes,false', 'nullable', 'string', 'min:5', 'max:300']], ['words.*' => 'Tell your guest why, in a few words.']);
        $trip = $this->mine($user, $id);
        $input['yes'] ? $this->trips->confirm($trip) : $this->trips->refuse($trip, (string) $input['words']);

        return back()->with('message', $input['yes'] ? 'Confirmed. The nights are closed, and you can write to each other.' : 'Your guest hears it from us.');
    }

    public function cancel(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->trips->cancel($this->mine($user, $id), $user);

        return back()->with('message', 'Cancelled. The nights are open again. Give the money back as you agreed.');
    }

    /** What a guest needs to get there and get in. */
    public function guide(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $text = ['nullable', 'string', 'max:1500'];
        $input = $request->validate(['way' => $text, 'door' => $text, 'wifi' => ['nullable', 'string', 'max:200'], 'tips' => $text]);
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
