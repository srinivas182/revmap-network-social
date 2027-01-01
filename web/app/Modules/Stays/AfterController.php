<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What happens between the booking and the last day: wishes, something that is wrong, and a guest who did not come. */
final class AfterController
{
    public function __construct(private readonly Wishes $wishes, private readonly Trips $trips, private readonly TripMoney $money) {}

    public function price(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $trip = $this->ofGuest($user, $id);
        $days = Trip::from($request);
        $why = $this->wishes->whyNot($trip, $days);

        return new JsonResponse(['why' => $why, 'extra' => $why === null ? $this->wishes->extra($trip, $days) : null]);
    }

    public function wish(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        /** @var array{kind: 'early'|'late'|'dates'} $input */
        $input = $request->validate(['kind' => ['required', Rule::in(['early', 'late', 'dates'])]]);
        $trip = $this->ofGuest($user, $id);
        $this->wishes->ask($trip, $input['kind'], Trip::of($request->input('arrive'), $request->input('leave'), $trip->guests));

        return back()->with('message', "{$trip->stay->user->firstName()} has your question.");
    }

    public function takeBack(#[CurrentUser] User $user, int $id, int $wish): RedirectResponse
    {
        $this->wishes->no(Wish::query()->where('stay_trip_id', $this->ofGuest($user, $id)->id)->findOrFail($wish), null, 'gone', false);

        return back()->with('message', 'Taken back. Your stay is as before.');
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['yes' => ['required', 'boolean'], 'words' => ['nullable', 'string', 'max:300']]);
        $wish = Wish::query()->whereHas('trip.stay', fn ($stay) => $stay->where('user_id', $user->id))->findOrFail($id);

        if ($wish->status !== 'asked') {
            return back()->with(['message' => 'This question is closed already.', 'tone' => 'bad']);
        }

        if (! $input['yes']) {
            $this->wishes->no($wish, $input['words'] ?? null);

            return back()->with('message', 'Your guest hears it from us.');
        }

        $trip = $this->wishes->yes($wish);
        $over = $this->money->over($trip);

        if ($over === 0) {
            return back()->with('message', 'Done. It stands with the stay.');
        }

        try {
            $this->money->giveBack($trip, $over);
        } catch (ValidationException) {
            return back()->with(['message' => 'Done, but Stripe did not send '.Fees::money($over).' back. Press “Give money back” at this guest.', 'tone' => 'bad']);
        }

        return back()->with('message', 'Done. '.Fees::money($over).' goes back to your guest.');
    }

    /** It goes into the chat, with photos, and the owner hears it at once. */
    public function problem(#[CurrentUser] User $user, Request $request, Conversations $talks, int $id): RedirectResponse
    {
        $input = $request->validate(['why' => ['required', Rule::in(array_keys(StayTrip::WRONG))], 'words' => ['required', 'string', 'min:5', 'max:1000'], 'files' => ['array', 'max:3'], 'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp']], ['why.*' => 'Choose what it is.', 'words.*' => 'Tell the owner in a few words.', 'files.*' => 'Use up to three photos, 10 MB each.']);
        $trip = $this->ofGuest($user, $id);
        abort_unless($trip->isHere(), 409, 'You can use this from the day you arrive until the day after you leave.');
        $files = array_values(array_filter((array) $request->file('files', [])));
        $trip->thread_id === null || $talks->say($trip->thread_id, $user, StayTrip::WRONG[$input['why']].'. '.$input['words'], $files);
        $this->trips->wrong($trip, $input['why'], $input['words']);

        return back()->with('message', "{$trip->stay->user->firstName()} knows it now.");
    }

    public function solved(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->trips->solved($this->ofOwner($user, $id));

        return back()->with('message', 'Your guest hears that it is solved.');
    }

    public function missed(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->trips->missed($this->ofOwner($user, $id));

        return back()->with('message', 'Noted. The nights that are left are open again.');
    }

    public function there(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->trips->there($this->ofGuest($user, $id));

        return back()->with('message', 'Thank you. A person at SRE looks at it.');
    }

    private function ofGuest(User $user, int $id): StayTrip
    {
        return StayTrip::query()->with(['stay.user', 'guest'])->where('guest_id', $user->id)->whereNull('extends_id')->findOrFail($id);
    }

    private function ofOwner(User $user, int $id): StayTrip
    {
        return StayTrip::query()->with(['stay.user', 'guest'])->whereNull('extends_id')->whereHas('stay', fn ($stay) => $stay->where('user_id', $user->id))->findOrFail($id);
    }
}
