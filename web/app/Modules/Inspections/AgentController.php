<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Platform\Roles\CurrentRole;
use App\Platform\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For the person who shows homes: the plan, the door and the hours. */
final class AgentController
{
    public function __construct(private readonly OpenTimes $times, private readonly Visits $visits, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Calendar $calendar): Response
    {
        $role = $this->current->get();
        $open = $this->times->of($user, $role, now()->toImmutable()->subHours(3), now()->toImmutable()->addDays(60));
        $counts = Booking::query()->toBase()->whereIn('visit_id', array_map(fn (OpenTime $one): int => $one->id, $open))->where('status', 'booked')->selectRaw('visit_id, sum(people) as booked, coalesce(sum(people) filter (where came_at is not null), 0) as came')->groupBy('visit_id')->get()->keyBy('visit_id');
        $private = Booking::query()->ranBy($user, $role)->where('is_private', true)->whereIn('status', ['asked', 'booked'])->where('ends_at', '>', now()->subHours(3))->orderBy('starts_at')->limit(300)->get();
        $homes = $private->pluck('listing_id')->unique()->mapWithKeys(fn (int $id): array => [$id => $this->times->home($id)]);
        $stops = array_map(fn (OpenTime $one): array => ['start' => $one->start, 'end' => $one->end, 'zone' => $one->home->zone, 'address' => $one->home->fullAddress, 'card' => ['kind' => 'open', 'id' => $one->id, 'homeId' => $one->homeId, 'address' => $one->home->fullAddress, 'zone' => $one->home->zone, 'start' => $one->start->toIso8601String(), 'end' => $one->end->toIso8601String(), 'fromCrm' => $one->home->fromCrm, 'booked' => (int) ($counts->get($one->id)->booked ?? 0), 'came' => (int) ($counts->get($one->id)->came ?? 0)]], $open);

        foreach ($private as $one) {
            $home = $homes[$one->listing_id];

            if ($home !== null) {
                $stops[] = ['start' => $one->starts_at, 'end' => $one->ends_at, 'zone' => $home->zone, 'address' => $home->fullAddress, 'card' => ['kind' => 'private', 'id' => $one->id, 'homeId' => $home->id, 'address' => $home->fullAddress, 'zone' => $home->zone, 'start' => $one->starts_at->toIso8601String(), 'end' => $one->ends_at->toIso8601String(), 'status' => $one->status, 'name' => $one->name, 'phone' => $one->phone, 'lead' => $one->lead_id, 'byVideo' => $one->by_video, 'video' => $one->room(), 'came' => $one->came_at === null ? 0 : $one->people]];
            }
        }

        usort($stops, fn (array $a, array $b): int => $a['start'] <=> $b['start']);
        $weeks = Booking::query()->ranBy($user, $role)->toBase()->whereNotNull('came_at')->where('came_at', '>=', now()->subWeeks(7)->startOfWeek())->selectRaw("date_trunc('week', came_at)::date as week, sum(people) as total")->groupBy('week')->pluck('total', 'week');
        $sent = Booking::query()->ranBy($user, $role)->toBase()->where('starts_at', '>', now()->subDays(30))->where('starts_at', '<', now())->where('status', 'booked')->selectRaw('count(*) filter (where came_at is not null) as came, count(*) filter (where feedback is not null) as said, count(*) filter (where feedback->>\'like\' = \'yes\') as likes')->first();

        return Inertia::render('inspections/index', [
            'days' => Route::days($stops), 'asks' => $private->where('status', 'asked')->count(), 'toThank' => FollowUpController::waiting($user, $role)->count(),
            'weeks' => array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => (int) ($weeks[$week] ?? 0)], range(7, 0)),
            'month' => ['came' => (int) ($sent->came ?? 0), 'said' => (int) ($sent->said ?? 0), 'likes' => (int) ($sent->likes ?? 0)],
            'homes' => $this->times->homes($user, $role), 'calendar' => $calendar->link($user), 'hours' => Hours::of($user->id)->only(['is_on', 'days', 'minutes', 'notice_hours']),
        ]);
    }

    /** What is over, with a search. The board of today stays short. */
    public function past(#[CurrentUser] User $user, Request $request): Response
    {
        $input = $request->validate(['find' => ['nullable', 'string', 'max:80'], 'result' => ['nullable', Rule::in(['came', 'missed', 'cancelled'])], 'kind' => ['nullable', Rule::in(['open', 'private'])], 'from' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d'], 'page' => ['nullable', 'integer', 'min:1']]);
        [$find, $result, $from, $until] = [trim($input['find'] ?? ''), $input['result'] ?? '', $input['from'] ?? '', $input['until'] ?? ''];
        $role = $this->current->get();
        $homes = $find === '' ? [] : array_keys(array_filter($this->times->homes($user, $role), fn (string $one): bool => str_contains(Str::lower($one), Str::lower($find))));
        $like = '%'.addcslashes($find, '%_\\').'%';
        $page = Booking::query()->ranBy($user, $role)->where('ends_at', '<', now())
            ->when($find !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('name', $like)->orWhereLike('phone', $like)->orWhereIn('listing_id', $homes)))
            ->when(($input['kind'] ?? '') !== '', fn ($query) => $query->where('is_private', ($input['kind'] ?? '') === 'private'))
            ->when($result === 'came', fn ($query) => $query->whereNotNull('came_at'))->when($result === 'missed', fn ($query) => $query->where('status', '<>', 'cancelled')->whereNull('came_at'))->when($result === 'cancelled', fn ($query) => $query->where('status', 'cancelled'))
            ->when($from !== '', fn ($query) => $query->where('starts_at', '>=', CarbonImmutable::parse($from, 'Australia/Melbourne')))->when($until !== '', fn ($query) => $query->where('starts_at', '<', CarbonImmutable::parse($until, 'Australia/Melbourne')->addDay()))
            ->orderByDesc('starts_at')->orderByDesc('id')->paginate(20);
        $seen = [];

        return Inertia::render('inspections/past', [
            'find' => $find, 'kind' => $input['kind'] ?? '', 'result' => $result, 'from' => $from, 'until' => $until, 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(),
            'rows' => array_map(function (Booking $one) use (&$seen): array {
                $home = $seen[$one->listing_id] ??= $this->times->home($one->listing_id);

                return ['id' => $one->id, 'name' => $one->name, 'address' => $home->fullAddress ?? 'A home that is gone', 'start' => $one->starts_at->toIso8601String(), 'zone' => $home->zone ?? 'Australia/Melbourne', 'isPrivate' => (bool) $one->is_private, 'came' => $one->came_at !== null, 'cancelled' => $one->status === 'cancelled', 'lead' => $one->lead_id, 'likes' => ['yes' => 'Likes it', 'maybe' => 'Not sure', 'no' => 'Not for them'][$one->feedback['like'] ?? ''] ?? null];
            }, $page->items()),
        ]);
    }

    public function add(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['home' => ['required', 'integer'], ...$this->timeRules(), 'weeks' => ['nullable', 'integer', 'min:1', 'max:8']]);
        $home = $this->mine($user, (int) $input['home']);
        [$start, $end] = $this->span($home, $input);
        $weeks = (int) ($input['weeks'] ?? 1);

        for ($week = 0; $week < $weeks; $week++) {
            // The same hour by the clock of the home, also after the clocks change.
            $this->times->put($home->id, null, $start->setTimezone($home->zone)->addWeeks($week)->utc(), $end->setTimezone($home->zone)->addWeeks($week)->utc());
        }

        return back()->with('message', $weeks === 1 ? 'Added. Buyers can book it as soon as they see the home.' : "Added for {$weeks} weeks. Buyers can book now.");
    }

    public function move(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $time = $this->open($user, $id);
        [$start, $end] = $this->span($time->home, $request->validate($this->timeRules()));
        $this->times->put($time->homeId, $id, $start, $end);

        return back()->with('message', 'Changed. Everyone who booked gets an email.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->open($user, $id);
        $this->times->drop($id);

        return back()->with('message', 'Taken away. Everyone who booked gets an email.');
    }

    /** The door of one open home. The page asks again by itself, so new visitors appear. */
    public function door(#[CurrentUser] User $user, Door $door, int $id): Response
    {
        $time = $this->open($user, $id);
        $all = Booking::query()->where('visit_id', $id)->where('status', 'booked')->orderByRaw('came_at desc nulls first')->orderBy('name')->get();

        return Inertia::render('inspections/run', [
            'visit' => ['id' => $id, 'address' => $time->home->fullAddress, 'zone' => $time->home->zone, 'start' => $time->start->toIso8601String(), 'end' => $time->end->toIso8601String(), 'link' => url('/in/'.$door->code($id)), 'agreement' => Visits::agreement($time->home), 'over' => $time->end->isPast()],
            'people' => $all->map(fn (Booking $one): array => ['id' => $one->id, 'key' => $one->key, 'name' => $one->name, 'phone' => $one->phone, 'email' => $one->email, 'people' => $one->people, 'came' => $one->came_at?->toIso8601String(), 'by' => $one->came_by, 'lead' => $one->lead_id, 'agreed' => $one->agreed !== null]),
        ]);
    }

    /** The agent types a visitor. It may arrive late, when the phone finds the network again. */
    public function visitor(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $time = $this->open($user, $id);
        $input = $request->validate(['key' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'email' => ['nullable', 'email:rfc,filter', 'max:190'], 'people' => ['nullable', 'integer', 'min:1', 'max:20'], 'agreed' => ['required', 'boolean'], 'at' => ['required', 'date', 'before:tomorrow']], []);
        $this->visits->arrive($time, ['name' => $input['name'], 'email' => isset($input['email']) ? Str::lower($input['email']) : null, 'phone' => $input['phone'] ?? null, 'people' => (int) ($input['people'] ?? 1)], null, 'agent', (bool) $input['agreed'], $input['key'], CarbonImmutable::parse($input['at']));

        return response()->json(['ok' => true]);
    }

    public function came(#[CurrentUser] User $user, int $id): JsonResponse|RedirectResponse
    {
        $booking = $this->booking($user, $id);

        // The visitor cancelled while this list was open. Going back brings the fresh list.
        if ($booking->status !== 'booked' && request()->header('X-Inertia')) {
            return back()->with('message', "{$booking->name} cancelled this visit. The list is up to date now.");
        }

        abort_unless($booking->status === 'booked', 409, 'The visitor cancelled this visit.');
        abort_unless($booking->starts_at->subHour()->isPast(), 409, 'You can mark visitors from one hour before the start.');

        if ($booking->came_at === null) {
            $booking->update(['came_at' => now(), 'came_by' => 'agent']);
            $this->visits->tell($booking, $this->home($booking), 'visited', null, by: $user->id);
        }

        return request()->expectsJson() && ! request()->header('X-Inertia') ? response()->json(['ok' => true]) : back()->with('message', "{$booking->name} is here.");
    }

    public function confirm(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $booking = $this->booking($user, $id);

        if ($booking->status === 'cancelled') {
            return back()->with('message', "{$booking->name} cancelled this visit. There is nothing to confirm.");
        }

        abort_unless($booking->is_private && $booking->starts_at->isFuture(), 409);
        $home = $this->home($booking);
        $input = $request->validate(['day' => ['nullable', 'date_format:Y-m-d'], 'time' => ['nullable', 'required_with:day', 'date_format:H:i']]);
        $start = isset($input['day']) ? CarbonImmutable::parse("{$input['day']} {$input['time']}", $home->zone)->utc() : null;

        if ($start !== null && $start->isPast()) {
            throw ValidationException::withMessages(['time' => 'Choose a time that is still to come.']);
        }

        $this->visits->confirm($booking, $home, $start);
        $booking->lead_id === null || $this->visits->tell($booking, $home, 'booked', 'Booked for '.Booking::when($booking->starts_at, $booking->ends_at, $home->zone), by: $user->id);

        return back()->with('message', "Booked. {$booking->name} gets an email.");
    }

    public function cancel(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $booking = $this->booking($user, $id);
        abort_unless($booking->ends_at->isFuture(), 409);
        $this->visits->cancel($booking, $this->home($booking), false, $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason']);

        return back()->with('message', "{$booking->name} gets an email with your reason.");
    }

    public function hours(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['is_on' => ['required', 'boolean'], 'days' => ['present', 'array'], 'days.*' => ['array', 'size:2'], 'days.*.*' => ['date_format:H:i'], 'minutes' => ['required', Rule::in([15, 20, 30, 45, 60])], 'notice_hours' => ['required', Rule::in([2, 12, 24, 48, 72])]]);
        $days = [];

        foreach ($input['days'] as $day => $hours) {
            if (! in_array((int) $day, range(1, 7), true) || $hours[0] >= $hours[1]) {
                throw ValidationException::withMessages(['days' => 'Each day must end after it starts.']);
            }

            $days[(int) $day] = [$hours[0], $hours[1]];
        }

        Hours::query()->updateOrCreate(['user_id' => $user->id], ['is_on' => (bool) $input['is_on'], 'days' => $days, 'minutes' => (int) $input['minutes'], 'notice_hours' => (int) $input['notice_hours']]);

        return back()->with('message', $input['is_on'] ? 'Saved. Buyers can ask for a time in these hours.' : 'Off. Buyers see only your open homes.');
    }

    public function renew(#[CurrentUser] User $user, Calendar $calendar): RedirectResponse
    {
        $calendar->renew($user);

        return back()->with('message', 'You have a new calendar address. The old one stopped.');
    }

    /** @return array<string, list<mixed>> */
    private function timeRules(): array
    {
        return ['day' => ['required', 'date_format:Y-m-d'], 'start' => ['required', 'date_format:H:i'], 'minutes' => ['required', Rule::in([15, 20, 30, 45, 60])]];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function span(VisitHome $home, array $input): array
    {
        $start = CarbonImmutable::parse("{$input['day']} {$input['start']}", $home->zone)->utc();

        $here = now($home->zone);

        if ($start->isPast()) {
            throw ValidationException::withMessages($input['day'] < $here->toDateString() ? ['day' => 'This day is over. Choose today or a later day.'] : ['start' => "This time is over. It is {$here->format('g:i a')} at the home now. Choose a later time."]);
        }

        if ($start->gt(now()->addMonths(6))) {
            throw ValidationException::withMessages(['day' => 'This is too far away. Choose a day before '.now($home->zone)->addMonths(6)->format('j F Y').'.']);
        }

        return [$start, $start->addMinutes((int) $input['minutes'])];
    }

    private function mine(User $user, int $homeId): VisitHome
    {
        abort_unless($this->times->mayRun($user, $this->current->get(), $homeId), 404);

        return $this->times->home($homeId) ?? abort(404);
    }

    private function open(User $user, int $id): OpenTime
    {
        $time = $this->times->find($id) ?? abort(404);
        abort_unless($this->times->mayRun($user, $this->current->get(), $time->homeId), 404);

        return $time;
    }

    private function booking(User $user, int $id): Booking
    {
        return Booking::query()->ranBy($user, $this->current->get())->findOrFail($id);
    }

    private function home(Booking $booking): VisitHome
    {
        return $this->times->home($booking->listing_id) ?? abort(404);
    }
}
