<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The calendar of the owner: all homes beside each other, and one home to change. */
final class CalendarController
{
    private const MOST_CALENDARS = 8;

    public function __construct(private readonly Desk $desk, private readonly Nights $nights) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $stays = Stay::query()->with('photos')->where('user_id', $user->id)->whereNotNull('title')->orderBy('title')->get();
        $wanted = $request->integer('stay');
        $one = $stays->firstWhere('id', $wanted) ?? $stays->first();
        $typed = $request->query('from');
        $today = Nights::today();
        $from = is_string($typed) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $typed) === 1 ? CarbonImmutable::parse($typed, 'UTC')->max($today)->min($today->addDays(Nights::AHEAD)) : $today;

        if ($one !== null && $one->calendar_key === null) {
            $one->update(['calendar_key' => Str::random(40)]);
        }

        return Inertia::render('stays/calendar', [
            'stays' => $stays->map(fn (Stay $stay): array => ['id' => $stay->id, 'name' => $stay->name(), 'photo' => $stay->photos->first()?->url('s'), 'price' => $stay->prices[1] ?? null])->values(),
            'from' => $from->toDateString(), 'days' => 28, 'all' => $stays->count() > 1 ? $this->nights->table(array_values($stays->modelKeys()), $from, 28) : [],
            'stay' => $one === null ? null : ['id' => $one->id, 'name' => $one->name(), 'nights' => (object) ($this->nights->table([$one->id], $today, Nights::AHEAD)[$one->id]), 'link' => url("/stays/calendar/{$one->calendar_key}.ics"), 'arrive' => $one->arrive],
            'calendars' => $one === null ? [] : Calendar::query()->where('stay_id', $one->id)->orderBy('id')->get()->map(fn (Calendar $calendar): array => ['id' => $calendar->id, 'name' => $calendar->name, 'site' => preg_replace('/^www\./', '', (string) parse_url($calendar->url, PHP_URL_HOST)), 'readAt' => $calendar->read_at?->toIso8601String(), 'problem' => $calendar->problem]),
        ]);
    }

    public function nights(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['first' => ['required', 'date_format:Y-m-d'], 'leave' => ['required', 'date_format:Y-m-d', 'after:first'], 'open' => ['required', 'boolean']]);
        $stay = $this->desk->mine($user, $id);
        $first = CarbonImmutable::parse($input['first'], 'UTC')->max(Nights::today());
        $leave = CarbonImmutable::parse($input['leave'], 'UTC')->min(Nights::today()->addDays(Nights::AHEAD));

        if ($leave->lessThanOrEqualTo($first)) {
            throw ValidationException::withMessages(['first' => 'Choose days from today on.']);
        }

        $this->nights->change($stay, $first, $leave, (bool) $input['open']);

        return back()->with('message', $input['open'] ? 'These nights are open again.' : 'These nights are closed.');
    }

    public function connect(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:40'], 'url' => ['required', 'string', 'max:1000']], ['name.required' => 'Choose the site.', 'url.required' => 'Paste the link of the calendar.']);
        $stay = $this->desk->mine($user, $id);
        // Some sites give the address as webcal, which is the same file.
        $url = (string) preg_replace('/^webcals?:/i', 'https:', trim($input['url']));
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));

        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! str_starts_with(Str::lower($url), 'https://') || ! str_contains($host, '.')) {
            throw ValidationException::withMessages(['url' => 'Paste the whole link, starting with https://']);
        }

        if ($host === parse_url(url('/'), PHP_URL_HOST)) {
            throw ValidationException::withMessages(['url' => 'This is our own link. It goes to the other site. Here we need the link from there.']);
        }

        $there = Calendar::query()->where('stay_id', $stay->id)->get();
        $there->contains(fn (Calendar $one): bool => $one->url === $url) && throw ValidationException::withMessages(['url' => 'This calendar is connected already.']);
        $there->count() >= self::MOST_CALENDARS && throw ValidationException::withMessages(['url' => 'A stay can have '.self::MOST_CALENDARS.' calendars.']);
        $calendar = Calendar::query()->create(['stay_id' => $stay->id, 'name' => $input['name'], 'url' => $url]);

        return $this->read($calendar);
    }

    public function again(#[CurrentUser] User $user, int $id, int $calendar): RedirectResponse
    {
        return $this->read(Calendar::query()->where('stay_id', $this->desk->mine($user, $id)->id)->findOrFail($calendar));
    }

    public function disconnect(#[CurrentUser] User $user, int $id, int $calendar): RedirectResponse
    {
        Calendar::query()->where('stay_id', $this->desk->mine($user, $id)->id)->findOrFail($calendar)->delete();

        return back()->with('message', 'Taken away. Its nights are open here again.');
    }

    /** For Airbnb, Booking.com and others: the nights that are closed here. Not those that came from another calendar, or two sites would send the same nights round and round. */
    public function file(string $key): HttpResponse
    {
        $stay = Stay::query()->where('calendar_key', $key)->firstOrFail();
        $blocks = Block::query()->where('stay_id', $stay->id)->whereNull('calendar_id')->where('ends', '>', now()->subDays(2)->toDateString())->orderBy('starts')->limit(1000)->get();

        return new HttpResponse(Ics::write(array_values($blocks->map(fn (Block $one): array => ['key' => "stay-{$stay->id}-{$one->starts->format('Ymd')}-{$one->ends->format('Ymd')}", 'starts' => $one->starts, 'ends' => $one->ends])->all())), 200, ['Content-Type' => 'text/calendar; charset=UTF-8', 'Content-Disposition' => 'inline; filename="sre-stay.ics"', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** Read at once, while the owner looks, so a wrong link shows right away. */
    private function read(Calendar $calendar): RedirectResponse
    {
        ReadCalendar::dispatchSync($calendar->id);
        $calendar->refresh();

        return $calendar->problem === null ? back()->with('message', "{$calendar->name} is connected.") : back()->with(['message' => $calendar->problem, 'tone' => 'bad']);
    }
}
