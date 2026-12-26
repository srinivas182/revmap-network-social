<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The video calls of one person, and the room that they always use. */
final readonly class VideoController
{
    public function __construct(private Rooms $rooms) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $mine = fn () => Room::query()->where(['user_id' => $user->id, 'is_on' => true]);
        $past = $mine()->where('ends_at', '<=', now())->where('starts_at', '>', now()->subDays(28));
        $weeks = $mine()->toBase()->where('starts_at', '>=', now()->subWeeks(7)->startOfWeek())->where('ends_at', '<=', now())->selectRaw("date_trunc('week', starts_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week');

        return Inertia::render('meet/index', [
            'link' => $this->rooms->own($user->id), 'services' => $this->rooms->services(),
            'numbers' => ['coming' => $mine()->where('ends_at', '>', now())->count(), 'month' => (clone $past)->count(), 'both' => (clone $past)->whereNotNull('guest_at')->whereNotNull('host_at')->count(), 'missed' => (clone $past)->whereNull('guest_at')->count()],
            'weeks' => array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => (int) ($weeks[$week] ?? 0)], range(7, 0)),
            'coming' => $mine()->where('ends_at', '>', now())->orderBy('starts_at')->limit(50)->get()->map(fn (Room $one): array => ['id' => $one->id, 'page' => "/meet/{$one->token}", 'state' => $one->state(), 'about' => $one->about, 'guest' => $one->guest, 'start' => $one->starts_at->toIso8601String(), 'end' => $one->ends_at->toIso8601String(), 'zone' => $one->zone, 'isThere' => $one->guest_at !== null]),
        ]);
    }

    public function save(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $link = trim((string) ($request->validate(['link' => ['nullable', 'string', 'max:300']])['link'] ?? ''));

        if ($link === '') {
            DB::table('meet_links')->where('user_id', $user->id)->delete();

            return back()->with('message', $this->rooms->services() === [] ? 'Removed. People can book by phone only.' : 'Removed. We make a new room for each call.');
        }

        $link = preg_match('#^https?://#i', $link) === 1 ? $link : "https://{$link}";
        VideoLink::isAt($link) || throw ValidationException::withMessages(['link' => 'Paste the whole link of your room in Google Meet, Zoom, Teams, Webex or Whereby.']);
        DB::table('meet_links')->upsert(['user_id' => $user->id, 'link' => $link, 'created_at' => now(), 'updated_at' => now()], ['user_id'], ['link', 'updated_at']);

        return back()->with('message', 'Saved. People can now choose a video call.');
    }
}
