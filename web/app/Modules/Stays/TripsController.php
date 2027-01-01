<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** The trips of a guest. */
final class TripsController
{
    public function __construct(private readonly Trips $trips, private readonly OwnerStripe $stripe) {}

    public function index(#[CurrentUser] User $user, CurrentRole $roles): Response
    {
        $new = Stay::query()->with('photos')->where('status', 'live')->orderByDesc('live_at')->limit(12)->get();
        $trips = StayTrip::query()->with(['stay.photos', 'stay.user'])->where('guest_id', $user->id)->where('status', '<>', 'paying')->orderByDesc('arrive')->limit(100)->get();

        return Inertia::render('stays/trips', [
            'firstName' => $user->firstName(), 'today' => Nights::today()->toDateString(), 'trips' => $trips->map($this->card(...))->values(),
            'stays' => $new->map(fn (Stay $one): array => ['id' => $one->id, 'slug' => $one->slug, 'name' => $one->name(), 'place' => "{$one->suburb} {$one->state}", 'photo' => $one->photos->first()?->url('l'), 'price' => Price::from($one), 'guests' => $one->guests, 'bedrooms' => $one->bedrooms])->values(),
            'isHost' => array_filter($roles->all($user), fn ($one): bool => $one->role === Role::Host) !== [],
        ]);
    }

    /** To sign in, or to make an account as a guest. After both the same booking opens again. */
    public function in(Request $request): RedirectResponse
    {
        $back = url('/trips/new').'?'.http_build_query($request->only(['stay', 'arrive', 'leave', 'guests', 'way']));

        if ($request->user() !== null) {
            return redirect($back);
        }

        $request->session()->put('url.intended', $back);

        return redirect($request->boolean('new') ? '/join?role=guest' : '/login');
    }

    /** The one page to book. Everyone may read it, and sending it needs an account. */
    public function start(Request $request, Nights $nights, Shown $shown): Response|RedirectResponse
    {
        $user = $request->user();
        $stay = Stay::query()->with(['photos', 'user'])->where('status', 'live')->where('slug', (string) $request->string('stay'))->firstOrFail();
        $trip = Trip::from($request);

        if ($trip->arrive === null || $trip->leave === null || $stay->user_id === $user?->id) {
            return redirect("/stays/{$stay->slug}");
        }

        if (! $request->session()->has("stay-went.{$stay->id}")) {
            $request->session()->put("stay-went.{$stay->id}", true);
            $shown->count($stay, 'went');
        }

        $price = Price::whole($stay, $trip->nights());
        $byCard = $this->mayPay($stay, $price);

        return Inertia::render('stays/booked', [
            'stay' => ['slug' => $stay->slug, 'name' => $stay->name(), 'place' => "{$stay->suburb} {$stay->state}", 'photo' => $stay->photos->first()?->url('l'), 'host' => $stay->user->firstName(), 'rules' => $stay->house_rules, 'cancelWords' => $stay->cancel === 'own' ? $stay->cancel_words : (Lists::CANCEL[$stay->cancel] ?? null), 'arrive' => $stay->arrive, 'leave' => $stay->leave],
            'trip' => $trip->view(), 'price' => $price, 'isFree' => $nights->isFree($stay, $trip->arrive, $trip->leave), 'terms' => Terms::now('guest')['points'], 'ways' => ['card' => $byCard, 'home' => $this->mayPayThere($stay, $byCard)], 'way' => $request->query('way') === 'home' ? 'home' : 'card', 'part' => $stay->pays === 'part' ? $stay->part : null, 'hours' => Trips::ANSWER, 'signedIn' => $user !== null,
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, Memberships $people, CurrentRole $roles): AnyResponse
    {
        $input = $request->validate(['stay' => ['required', 'string', 'max:120'], 'agree' => ['accepted'], 'pay' => ['sometimes', 'boolean']], ['agree.accepted' => 'Please say yes to the rules first.']);
        $stay = Stay::query()->with('user')->where('status', 'live')->where('slug', $input['stay'])->firstOrFail();
        $trip = Trip::of($request->input('arrive'), $request->input('leave'), $request->input('guests'));
        $price = Price::whole($stay, $trip->nights());
        $byCard = $this->mayPay($stay, $price);
        $pays = (bool) ($input['pay'] ?? false);

        if ($pays ? ! $byCard : ! $this->mayPayThere($stay, $byCard)) {
            throw ValidationException::withMessages(['trip' => $pays ? 'Paying by card is not open for this home now. Load the page again.' : 'This owner takes bookings only with a card.']);
        }

        $this->trips->clear($user, $stay);
        $one = $this->trips->ask($user, $stay, $trip, $pays ? 'paying' : 'asked');

        // Who books a stay is a guest from now on, and stays in the role they use.
        if (array_filter($roles->all($user), fn ($role): bool => $role->role === Role::Guest) === []) {
            $last = $user->last_role;
            $people->join($user, Role::Guest);
            $last === null || $user->forceFill(['last_role' => $last])->save();
        }

        if (! $pays) {
            return redirect("/trips/{$one->id}")->with('message', "{$stay->user->firstName()} has your booking. You get an answer in ".Trips::ANSWER.' hours.');
        }

        $cents = 100 * ($price['now'] ?? 0);

        return Inertia::location($this->stripe->page($one->load(['stay', 'guest']), $cents));
    }

    public function show(#[CurrentUser] User $user, Reviews $reviews, int $id): Response|RedirectResponse
    {
        $trip = StayTrip::query()->with(['stay.photos', 'stay.user'])->where('guest_id', $user->id)->findOrFail($id);

        if ($trip->status === 'paying') {
            $state = $this->trips->settle($trip);

            if ($state !== 'paid') {
                return redirect("/stays/{$trip->stay->slug}?arrive={$trip->arrive->toDateString()}&leave={$trip->leave->toDateString()}&guests={$trip->guests}")->with(['message' => $state === 'gone' ? 'Nothing was paid, so nothing is booked.' : 'We do not see the payment yet. Did you pay? Open My trips in a minute.', 'tone' => 'bad']);
            }

            $trip->refresh();
        }

        $stay = $trip->stay;
        $isSure = $trip->status === 'confirmed';
        $wrote = Review::query()->where('stay_trip_id', $trip->id)->get()->keyBy('side');
        $guide = $isSure ? ($stay->guide ?? []) : [];

        return Inertia::render('stays/trip', [
            'trip' => [...$this->card($trip), 'words' => $trip->words, 'paid' => $trip->paid, 'thread' => $trip->thread_id, 'isNear' => $trip->isNear()],
            'stay' => ['slug' => $stay->status === 'live' ? $stay->slug : null, 'host' => $stay->user->firstName(), 'arrive' => $stay->arrive, 'leave' => $stay->leave, 'rules' => $stay->house_rules, 'cancelWords' => $stay->cancel === 'own' ? $stay->cancel_words : (Lists::CANCEL[$stay->cancel] ?? null), 'address' => $isSure ? $stay->address() : null],
            // How to get in comes on the day before. An account that somebody else opens weeks ahead has no code.
            'guide' => ['way' => $guide['way'] ?? null, 'tips' => $guide['tips'] ?? null, 'door' => $trip->isNear() ? ($guide['door'] ?? null) : null, 'wifi' => $trip->isNear() ? ($guide['wifi'] ?? null) : null, 'hasDoor' => filled($guide['door'] ?? null)],
            'review' => ['mayWrite' => $reviews->isOpen($trip) && ! $wrote->has('guest'), 'mine' => $wrote->get('guest')?->only(['stars', 'words']), 'theirs' => $wrote->get('owner')?->shown_at === null || $wrote->get('owner')->hidden_at !== null ? null : $wrote->get('owner')->only(['stars', 'words'])],
            'today' => Nights::today()->toDateString(), 'terms' => Terms::now('guest')['points'],
        ]);
    }

    public function cancel(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $trip = StayTrip::query()->where('guest_id', $user->id)->findOrFail($id);
        abort_if($trip->arrive->lessThanOrEqualTo(Nights::today()) && $trip->status === 'confirmed', 409, 'Your stay has started. Speak with the owner.');
        $this->trips->cancel($trip, $user);

        return back()->with('message', $trip->paid === null ? 'Cancelled. The owner knows it.' : 'Cancelled. Speak with the owner about the money.');
    }

    /** For the calendar of the guest. */
    public function file(#[CurrentUser] User $user, int $id): HttpResponse
    {
        $trip = StayTrip::query()->with('stay')->where(['guest_id' => $user->id, 'status' => 'confirmed'])->findOrFail($id);

        return new HttpResponse(Ics::write([['key' => "trip-{$trip->id}", 'starts' => $trip->arrive, 'ends' => $trip->leave]], "{$trip->stay->name()}, {$trip->stay->address()}"), 200, ['Content-Type' => 'text/calendar; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="my-stay.ics"', 'Cache-Control' => 'no-store']);
    }

    /** @param array{nights: int, cleaning: int, total: int, now: int|null, off: int}|null $price */
    private function mayPay(Stay $stay, ?array $price): bool
    {
        return ($price['now'] ?? null) !== null && $this->stripe->isReady($stay->user_id);
    }

    private function mayPayThere(Stay $stay, bool $byCard): bool
    {
        return ! $byCard || $stay->pay_at_home;
    }

    /** @return array<string, mixed> */
    private function card(StayTrip $one): array
    {
        return ['id' => $one->id, 'name' => $one->stay->name(), 'place' => "{$one->stay->suburb} {$one->stay->state}", 'photo' => $one->stay->photos->first()?->url('l'), 'host' => $one->stay->user->firstName(), 'arrive' => $one->arrive->toDateString(), 'leave' => $one->leave->toDateString(), 'nights' => $one->nights(), 'guests' => $one->guests, 'total' => $one->total, 'status' => $one->status, 'left' => (int) CarbonImmutable::parse(Nights::today()->toDateString(), 'UTC')->diffInDays($one->arrive)];
    }
}
