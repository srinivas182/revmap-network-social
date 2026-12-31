<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Listings\Contracts\EarlyDoor;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use App\Platform\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For the person who wants to see a home. No account is needed: the link in the email opens their visit. */
final class VisitorController
{
    private const SAY = ['name.required' => 'Write your name.', 'email.required' => 'We send the time to your email.', 'name.regex' => 'Write your name with letters only.', 'agree.accepted' => 'Tick the box, so we may tell the agent.', 'agreement.in' => 'Something changed on this page. Please open the form again.', 'visit.required_without' => 'Choose a time.', 'email.required_without' => 'Give a phone number or an email.'];

    public function __construct(private readonly OpenTimes $times, private readonly Visits $visits, private readonly VideoRooms $rooms) {}

    public function show(#[CurrentUser] ?User $user, int $id): JsonResponse
    {
        $home = $this->home($id);
        abort_if(($home->isEarly && ! app(EarlyDoor::class)->mayOpen($id, $user?->id)) || ! app(Offers::class)->sees($user, $home), 404);

        if ($user === null && $this->needsAccount()) {
            return response()->json(['members' => true]);
        }

        return response()->json([...$this->choices($home), 'to' => $home->host, 'agreement' => Visits::agreement($home), 'video' => $this->rooms->offers($home->agentId), 'name' => $user?->name, 'email' => $user?->email, 'phone' => $user?->phone]);
    }

    public function book(#[CurrentUser] ?User $user, Request $request, int $id): JsonResponse
    {
        $home = $this->home($id);
        abort_if(($home->isEarly && ! app(EarlyDoor::class)->mayOpen($id, $user?->id)) || ! app(Offers::class)->sees($user, $home), 404);
        abort_if($user === null && $this->needsAccount(), 409, 'Sign in to book a visit.');
        $input = $request->validate(['visit' => ['nullable', 'required_without:at', 'integer'], 'at' => ['nullable', 'date'], ...self::person($home), 'email' => ['required', 'email:rfc,filter', 'max:190'], 'people' => ['nullable', 'integer', 'min:1', 'max:20'], 'video' => ['nullable', 'boolean']], self::SAY);

        // People never see this box. A program that fills in every box does.
        if (filled($request->input('company_url'))) {
            return response()->json(['ok' => true, 'asked' => false]);
        }

        $person = self::who($input);
        $booking = isset($input['visit']) ? $this->visits->book($this->time($home, (int) $input['visit']), $person, $user) : $this->visits->ask($home, CarbonImmutable::parse($input['at'])->utc(), $person, $user, $request->boolean('video') && $this->rooms->offers($home->agentId));

        // The link itself goes only to the email, so nobody can open another person's visit by typing their address.
        return response()->json(['ok' => true, 'asked' => $booking->status === 'asked', 'mine' => $user !== null]);
    }

    private function needsAccount(): bool
    {
        return (bool) app(Settings::class)->get('inspections.sign-in');
    }

    public function mine(#[CurrentUser] User $user, Calendar $calendar): Response
    {
        $all = Booking::query()->whereNull('cleared_at')->where(fn (Builder $any) => $any->where('person_id', $user->id)->when($user->email_verified_at !== null, fn (Builder $query) => $query->orWhere('email', $user->email)))->where('starts_at', '>', now()->subYear())->orderBy('starts_at')->limit(200)->get();
        $homes = $all->pluck('listing_id')->unique()->mapWithKeys(fn (int $id): array => [$id => $this->times->home($id)]);
        $card = fn (Booking $one): array => $this->card($one, $homes[$one->listing_id]);
        $coming = $all->filter(fn (Booking $one): bool => $one->status !== 'cancelled' && $one->ends_at->isFuture())->filter(fn (Booking $one): bool => $homes[$one->listing_id] !== null);
        $past = $all->filter(fn (Booking $one): bool => $one->ends_at->isPast() && $one->status === 'booked' && $homes[$one->listing_id] !== null)->reverse()->take(20);

        return Inertia::render('inspections/mine', [
            'days' => Route::days(array_values($coming->map(fn (Booking $one): array => ['card' => [...$card($one), 'link' => "/visit/{$one->token}"], 'start' => $one->starts_at, 'end' => $one->ends_at, 'zone' => $homes[$one->listing_id]->zone ?? 'Australia/Melbourne', 'address' => $homes[$one->listing_id]->address ?? ''])->all())),
            'past' => $past->map(fn (Booking $one): array => [...$card($one), 'link' => "/visit/{$one->token}"])->values(), 'calendar' => $calendar->link($user),
        ]);
    }

    public function visit(string $token): Response
    {
        $booking = $this->booking($token);
        $home = $this->times->home($booking->listing_id) ?? abort(404);

        return Inertia::render('inspections/visit', [
            'visit' => [...$this->card($booking, $home), 'news' => $booking->came_at === null || $booking->email === null || ! $home->isOpen || ! app(Features::class)->enabled('inspections.weekly') ? null : $booking->quiet_at === null, 'token' => $booking->token, 'name' => Str::before($booking->name, ' '), 'reason' => $booking->reason, 'phone' => $home->phone, 'directions' => 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($home->address)],
            'choices' => $booking->status !== 'cancelled' && $booking->starts_at->isFuture() && $home->isOpen ? $this->choices($home, $booking) : null,
        ]);
    }

    public function change(Request $request, string $token): RedirectResponse
    {
        $booking = $this->booking($token);
        abort_unless($booking->status !== 'cancelled' && $booking->starts_at->isFuture(), 409);
        $home = $this->home($booking->listing_id);
        $input = $request->validate(['visit' => ['nullable', 'required_without:at', 'integer'], 'at' => ['nullable', 'date']], self::SAY);
        $this->visits->change($booking, $home, isset($input['visit']) ? $this->time($home, (int) $input['visit']) : CarbonImmutable::parse($input['at'])->utc());

        return back()->with('message', $booking->status === 'asked' ? 'We asked the agent. You get an email when they say yes.' : 'Changed. Your calendar changes with the email.');
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $booking = $this->booking($token);
        abort_unless($booking->ends_at->isFuture(), 409);
        $this->visits->cancel($booking, $this->times->home($booking->listing_id) ?? abort(404), true, $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null);

        return back()->with('message', 'Cancelled. Thank you for telling us.');
    }

    public function feedback(Request $request, Post $post, string $token): RedirectResponse
    {
        $booking = $this->booking($token);
        abort_unless($booking->starts_at->isPast() && $booking->status === 'booked', 409);
        $input = $request->validate(['like' => ['required', Rule::in(['yes', 'maybe', 'no'])], 'price' => ['nullable', Rule::in(['high', 'right', 'low'])], 'next' => ['array', 'max:2'], 'next.*' => [Rule::in(['visit', 'contract'])], 'words' => ['nullable', 'string', 'max:500']], ['like.required' => 'Choose one.']);
        $home = $this->times->home($booking->listing_id) ?? abort(404);
        $isFirst = $booking->feedback === null;
        $booking->update(['feedback' => ['like' => $input['like'], 'price' => $input['price'] ?? null, 'next' => array_values($input['next'] ?? []), 'words' => $input['words'] ?? null, 'at' => now()->toIso8601String()]]);
        $words = self::said($booking);
        $wants = array_values($input['next'] ?? []);
        $this->visits->tell($booking, $home, 'feedback', $words, $wants !== [] || $input['like'] === 'yes', $wants);
        $isFirst && $booking->agreed !== null && $post->heard($booking, $home, $words);

        return back()->with('message', 'Thank you. The agent has your answer.');
    }

    /** The weekly news about the home, on or off. */
    public function news(Request $request, string $token): RedirectResponse
    {
        $booking = $this->booking($token);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        // One person may have come twice. Stop means stop.
        Booking::query()->where(['listing_id' => $booking->listing_id, 'email' => $booking->email])->update(['quiet_at' => $on ? null : now()]);

        return back()->with('message', $on ? 'You hear from us once a week.' : 'Stopped. You hear nothing more about this home.');
    }

    public function entry(string $token): HttpResponse
    {
        $booking = $this->booking($token);

        return response(Ics::invite($booking, $this->times->home($booking->listing_id) ?? abort(404))['text'], 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="visit.ics"']);
    }

    public function door(#[CurrentUser] ?User $user, Door $door, string $code): Response
    {
        $time = $door->open($code);

        return Inertia::render('inspections/door', $time === null ? ['home' => null] : [
            'inside' => $user !== null, 'home' => ['address' => $time->home->address, 'host' => $time->home->host, 'link' => $time->home->link], 'code' => $code, 'agreement' => Visits::agreement($time->home), 'person' => ['name' => $user?->name, 'email' => $user?->email, 'phone' => $user?->phone],
        ]);
    }

    public function arrive(#[CurrentUser] ?User $user, Request $request, Door $door, string $code): JsonResponse
    {
        $time = $door->open($code) ?? abort(410, 'This open home has ended.');

        // A member types one number, and we know the rest. The answer says no name, so nobody can look somebody up here.
        if (filled($request->input('member'))) {
            $request->validate(['member' => ['string', 'max:30'], 'key' => ['required', 'uuid'], ...Arr::only(self::person($time->home), ['agree', 'agreement'])], self::SAY);
            $member = User::ofMember((string) $request->input('member')) ?? throw ValidationException::withMessages(['member' => 'We do not find this. Type the member code from My profile. A mobile only works when you have confirmed it there. Or choose No and type your name.']);
            $this->visits->arrive($time, ['name' => $member->name, 'email' => $member->email, 'phone' => $member->phone, 'people' => max(1, min(20, $request->integer('people', 1)))], $member, 'qr', true, (string) $request->input('key'));

            return response()->json(['ok' => true]);
        }

        $input = $request->validate([...self::person($time->home), 'email' => ['nullable', 'required_without:phone', 'email:rfc,filter', 'max:190'], 'people' => ['nullable', 'integer', 'min:1', 'max:20'], 'key' => ['required', 'uuid']], self::SAY);
        filled($request->input('company_url')) || $this->visits->arrive($time, self::who($input), $user, 'qr', true, $input['key']);
        // Who joins at the door comes back to this home.
        $user !== null || $request->session()->put('url.intended', url($time->home->link));

        return response()->json(['ok' => true]);
    }

    /** What someone said after a visit, in one line for the agent. */
    public static function said(Booking $booking): string
    {
        $said = $booking->feedback;

        return $said === null ? '' : implode('. ', array_filter([
            ['yes' => 'Likes it', 'maybe' => 'Not sure yet', 'no' => 'Not for them'][$said['like']] ?? '', $said['price'] === null ? null : 'Price: '.(['high' => 'too high', 'right' => 'about right', 'low' => 'low'][$said['price']] ?? ''),
            in_array('contract', $said['next'], true) ? 'Wants the contract' : null, in_array('visit', $said['next'], true) ? 'Wants to come again' : null, $said['words'],
        ]));
    }

    /** @return array<string, list<mixed>> */
    private static function person(VisitHome $home): array
    {
        return ['name' => ['required', 'string', 'max:80', 'regex:/^[^<>:\/]+$/u'], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'agree' => ['accepted'], 'agreement' => ['required', Rule::in([Visits::agreement($home)])]];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string, email: string|null, phone: string|null, people: int}
     */
    private static function who(array $input): array
    {
        return ['name' => trim((string) $input['name']), 'email' => isset($input['email']) ? Str::lower($input['email']) : null, 'phone' => $input['phone'] ?? null, 'people' => (int) ($input['people'] ?? 1)];
    }

    /** @return array{times: list<array{id: int, start: string, end: string}>, slots: list<string>, zone: string, minutes: int} */
    private function choices(VisitHome $home, ?Booking $booking = null): array
    {
        return [
            'times' => array_values(array_map(fn (OpenTime $one): array => ['id' => $one->id, 'start' => $one->start->toIso8601String(), 'end' => $one->end->toIso8601String()], array_filter($this->times->next($home->id), fn (OpenTime $one): bool => $one->id !== $booking?->visit_id))),
            'slots' => array_map(fn (CarbonImmutable $one): string => $one->toIso8601String(), $this->visits->slots($home, $booking?->id)), 'zone' => $home->zone, 'minutes' => $this->visits->minutes($home),
        ];
    }

    /** @return array<string, mixed> */
    private function card(Booking $one, ?VisitHome $home): array
    {
        return ['id' => $one->id, 'listing' => $one->listing_id, 'address' => $home?->address, 'home' => $home?->link, 'host' => $home?->host, 'start' => $one->starts_at->toIso8601String(), 'end' => $one->ends_at->toIso8601String(), 'zone' => $home->zone ?? 'Australia/Melbourne', 'status' => $one->status, 'private' => $one->is_private, 'byVideo' => $one->by_video, 'video' => $one->room(), 'people' => $one->people, 'came' => $one->came_at !== null, 'feedback' => $one->feedback, 'over' => $one->starts_at->isPast()];
    }

    private function home(int $id): VisitHome
    {
        $home = $this->times->home($id);

        return $home !== null && $home->isOpen ? $home : abort(404);
    }

    private function time(VisitHome $home, int $id): OpenTime
    {
        $time = $this->times->find($id);

        return $time !== null && $time->homeId === $home->id && $time->end->isFuture() ? $time : throw ValidationException::withMessages(['visit' => 'This time is not on any more. Please choose another.']);
    }

    private function booking(string $token): Booking
    {
        return Booking::query()->where('token', $token)->whereNull('cleared_at')->firstOrFail();
    }
}
