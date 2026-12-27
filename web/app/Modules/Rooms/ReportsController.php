<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** HQ sees what someone reported, with the lines around it. It cannot read along in a room. */
final readonly class ReportsController
{
    public function __construct(private Rooms $rooms, private Audit $audit, private Conversations $talks) {}

    public function index(): Response
    {
        $rows = DB::table('room_reports')->whereNull('decided_at')->selectRaw('message_id, min(created_at) as at, count(*) as total, max(why) as why')->groupBy('message_id')->orderBy('at')->limit(20)->get();
        $rows->isEmpty() || $this->audit->record('rooms.reports-read', 'reports', after: ['messages' => $rows->pluck('message_id')->all()]);

        return Inertia::render('rooms/reports', [
            'reports' => $rows->map(function (stdClass $one): array {
                $line = Line::query()->with('user:id,name')->findOrFail((int) $one->message_id);
                $room = Room::query()->findOrFail($line->room_id);
                $around = Line::query()->with('user:id,name')->where('room_id', $line->room_id)->whereBetween('id', [$line->id - 60, $line->id + 60])->orderByRaw('abs(id - ?)', [$line->id])->limit(7)->get()->sortBy('id');

                return ['id' => $line->id, 'group' => $this->rooms->name($room), 'who' => $line->user->name ?? 'Someone who left', 'whoId' => $line->user_id, 'why' => Rooms::WHY[$one->why] ?? 'Something else', 'total' => (int) $one->total, 'at' => (string) $one->at, 'lines' => array_values($around->map(fn (Line $other): array => ['id' => $other->id, 'who' => $other->user->name ?? 'Someone who left', 'words' => $other->words, 'isIt' => $other->id === $line->id])->all())];
            }),
            'rooms' => Room::query()->orderByDesc('last_id')->limit(200)->get()->map(fn (Room $one): array => ['id' => $one->id, 'name' => $this->rooms->name($one), 'people' => count($one->inside()), 'week' => Line::query()->where('room_id', $one->id)->where('created_at', '>', now()->subWeek())->count(), 'isShut' => $one->shut_at !== null, 'isOpen' => $one->is_open]),
        ]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, int $line): RedirectResponse
    {
        $decision = (string) $request->validate(['decision' => ['required', Rule::in(['fine', 'removed', 'stopped'])]])['decision'];
        $one = Line::query()->findOrFail($line);
        $room = Room::query()->findOrFail($one->room_id);
        abort_if(DB::table('room_reports')->where('message_id', $line)->whereNull('decided_at')->update(['decision' => $decision, 'decided_by' => $user->id, 'decided_at' => now()]) === 0, 404);
        $decision !== 'fine' && $one->removed_at === null && $this->rooms->remove($one, $user, $room);

        // They write to nobody any more, in a room or a chat.
        if ($decision === 'stopped' && $one->user_id !== null) {
            $this->talks->stop($one->user_id);
        }

        $this->audit->record("room.report-{$decision}", "room:{$room->id}", after: ['message' => $line]);

        return back()->with('message', match ($decision) {
            'fine' => 'It stays.', 'removed' => 'Removed for everyone.', default => 'Removed. This person cannot write to others any more.'
        });
    }

    public function shut(Request $request, int $room): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $one = Room::query()->findOrFail($room);
        $one->update(['shut_at' => $on ? now() : null]);
        $this->audit->record($on ? 'room.shut' : 'room.opened', "room:{$room}");
        $this->rooms->nudge($one);

        return back()->with('message', $on ? 'Closed for everyone.' : 'Open again.');
    }
}
