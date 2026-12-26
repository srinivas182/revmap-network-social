<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Models\User;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final readonly class RoomsController
{
    public function __construct(private Rooms $rooms, private Audit $audit) {}

    public function index(#[CurrentUser] User $user): Response|RedirectResponse
    {
        $groups = $this->rooms->groups($user);

        return $groups === [] ? Inertia::render('rooms/none') : redirect("/rooms/{$groups[0]['id']}");
    }

    public function show(#[CurrentUser] User $user, int $group): Response
    {
        [$mine, $room] = $this->find($user, $group);
        $me = $room?->person($user->id);
        $isIn = $room !== null && $room->isLive() && $me !== null && $me->removed_at === null;
        $isIn && $this->rooms->seen($room, $user);

        return Inertia::render('rooms/show', [
            'groups' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name']], $this->rooms->groups($user)),
            'group' => ['id' => $mine['id'], 'name' => $mine['name'], 'isManager' => $mine['isManager']],
            'room' => $room === null ? null : ['id' => $room->id, 'isOpen' => $room->is_open, 'isShut' => $room->shut_at !== null, 'onlyManagers' => $room->only_managers],
            'me' => $me === null ? null : ['isIn' => $isIn, 'isOut' => $me->removed_at !== null, 'isSilent' => (bool) $me->is_silent, 'quietUntil' => $me->quiet_until !== null && now()->lt($me->quiet_until) ? (string) $me->quiet_until : null],
            'first' => $isIn ? $this->rooms->lines($room, $user, $mine['isManager']) : null,
            'people' => $isIn ? $this->people($room, $mine['isManager']) : [], 'total' => $room === null ? 0 : count($room->inside()), 'why' => Rooms::WHY,
        ]);
    }

    /** Opens the room, closes it, or lets only the managers write. */
    public function set(#[CurrentUser] User $user, Request $request, int $group): RedirectResponse
    {
        [$mine, $room] = $this->find($user, $group);
        abort_unless($mine['isManager'], 403);
        $input = $request->validate(['open' => ['nullable', 'boolean'], 'only_managers' => ['nullable', 'boolean']]);

        if ($room === null) {
            abort_unless((bool) ($input['open'] ?? false), 404);
            $room = Room::query()->create(['group_id' => $group, 'opened_by' => $user->id]);
            $this->rooms->enter($room, $user);
        } else {
            abort_if($room->shut_at !== null, 422, 'SRE closed this room. Write to SRE Support.');
            $room->update(array_filter(['is_open' => $input['open'] ?? null, 'only_managers' => $input['only_managers'] ?? null], fn (mixed $one): bool => $one !== null));
        }

        $this->audit->record('room.set', "room:{$room->id}", after: $input);
        $this->rooms->nudge($room);

        return back()->with('message', isset($input['open']) ? ($input['open'] ? 'The room is open. Your supporters can join.' : 'The room is closed.') : (($input['only_managers'] ?? false) ? 'Only managers write now.' : 'Everyone can write now.'));
    }

    public function join(#[CurrentUser] User $user, Request $request, int $group): RedirectResponse
    {
        [, $room] = $this->live($user, $group);
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Please say yes to the rules first.']);
        $this->rooms->enter($room, $user);

        return redirect("/rooms/{$group}")->with('message', 'You are in.');
    }

    public function leave(#[CurrentUser] User $user, int $group): RedirectResponse
    {
        [, $room] = $this->live($user, $group);
        // Someone who was taken out cannot come back by leaving.
        DB::table('room_people')->where(['room_id' => $room->id, 'user_id' => $user->id])->whereNull('removed_at')->whereNull('quiet_until')->delete()
            || $room->put($user->id, ['is_silent' => true]);

        return redirect('/dashboard')->with('message', 'You left the room.');
    }

    public function silent(#[CurrentUser] User $user, Request $request, int $group): RedirectResponse
    {
        [, $room] = $this->inside($user, $group);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $room->put($user->id, ['is_silent' => $on]);

        return back()->with('message', $on ? 'No more signs from this room.' : 'You get a sign when there is something new.');
    }

    public function news(#[CurrentUser] User $user, Request $request, int $group): JsonResponse
    {
        [$mine, $room] = $this->inside($user, $group);
        $input = $request->validate(['before' => ['nullable', 'integer', 'min:1'], 'look' => ['nullable', 'boolean']]);
        ($input['look'] ?? false) && $this->rooms->seen($room, $user);
        // What was removed since stands in the last page, so that comes again.
        $before = isset($input['before']) ? (int) $input['before'] : null;

        return response()->json([...$this->rooms->lines($room, $user, $mine['isManager'], before: $before), 'total' => count($room->inside()), 'onlyManagers' => $room->only_managers]);
    }

    public function send(#[CurrentUser] User $user, Request $request, int $group): JsonResponse
    {
        [$mine, $room] = $this->inside($user, $group);
        $input = $request->validate(['words' => ['required', 'string', 'max:2000'], 'key' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9-]+$/']], ['words.required' => 'Write something first.', 'words.max' => 'Please keep it under 2,000 letters.']);
        $this->rooms->write($room, $user, $mine['isManager'], trim((string) $input['words']), (string) $input['key']);

        return response()->json($this->rooms->lines($room, $user, $mine['isManager']));
    }

    public function drop(#[CurrentUser] User $user, int $group, int $line): JsonResponse
    {
        [$mine, $room] = $this->inside($user, $group);
        $one = $this->line($room, $line);
        abort_unless($mine['isManager'] || $one->user_id === $user->id, 403);
        $this->rooms->remove($one, $user, $room);
        // The manager looked at it, so SRE need not.
        $one->user_id === $user->id || DB::table('room_reports')->where('message_id', $one->id)->whereNull('decided_at')->where('why', '<>', 'scam')->update(['decision' => 'removed', 'decided_by' => $user->id, 'decided_at' => now()]);

        return response()->json($this->rooms->lines($room->refresh(), $user, $mine['isManager']));
    }

    public function pin(#[CurrentUser] User $user, int $group, int $line): JsonResponse
    {
        [$mine, $room] = $this->inside($user, $group);
        abort_unless($mine['isManager'], 403);
        $room->update(['pinned_id' => $room->pinned_id === $line ? null : $this->line($room, $line)->id]);
        $this->rooms->nudge($room);

        return response()->json($this->rooms->lines($room, $user, true));
    }

    public function report(#[CurrentUser] User $user, Request $request, int $group, int $line): JsonResponse
    {
        [$mine, $room] = $this->inside($user, $group);
        $one = $this->line($room, $line);
        abort_if($one->user_id === $user->id, 422);
        $this->rooms->report($one, $user, (string) $request->validate(['why' => ['required', Rule::in(array_keys(Rooms::WHY))]], ['why.required' => 'Choose what is wrong.'])['why']);
        $this->rooms->nudge($room);

        return response()->json($this->rooms->lines($room, $user, $mine['isManager']));
    }

    /** A manager asks someone to wait, takes them out, or lets them back in. */
    public function person(#[CurrentUser] User $user, Request $request, int $group, int $person): RedirectResponse
    {
        [$mine, $room] = $this->inside($user, $group);
        abort_unless($mine['isManager'] && $person !== $user->id && $room->person($person) !== null, 403);
        $do = (string) $request->validate(['do' => ['required', Rule::in(['day', 'week', 'out', 'back'])]])['do'];
        $other = User::query()->findOrFail($person);
        // Managers cannot turn against each other. SRE decides then.
        abort_if($this->rooms->group($other, $group)['isManager'] ?? false, 422, 'This is a manager too. Write to SRE Support.');
        $room->put($person, match ($do) {
            'day' => ['quiet_until' => now()->addDay()], 'week' => ['quiet_until' => now()->addWeek()], 'out' => ['removed_at' => now()], default => ['quiet_until' => null, 'removed_at' => null]
        });
        $this->audit->record("room.person-{$do}", "room:{$room->id}", after: ['person' => $person]);
        $this->rooms->nudge($room);

        return back()->with('message', match ($do) {
            'day' => "{$other->firstName()} can write again tomorrow.", 'week' => "{$other->firstName()} can write again in a week.", 'out' => "{$other->firstName()} is out of the room.", default => "{$other->firstName()} can read and write again."
        });
    }

    /** @return list<array<string, mixed>> */
    private function people(Room $room, bool $isManager): array
    {
        $rows = DB::table('room_people')->join('users', 'users.id', '=', 'user_id')->where('room_id', $room->id)->when(! $isManager, fn ($query) => $query->whereNull('removed_at'))->orderBy('name')->limit(300)->get(['user_id', 'name', 'quiet_until', 'removed_at']);

        return array_values($rows->map(fn (stdClass $one): array => ['id' => (int) $one->user_id, 'name' => $one->name, 'state' => ! $isManager ? null : ($one->removed_at !== null ? 'out' : ($one->quiet_until !== null && now()->lt($one->quiet_until) ? 'waits' : null))])->all());
    }

    private function line(Room $room, int $id): Line
    {
        return Line::query()->where('room_id', $room->id)->whereNull('removed_at')->findOrFail($id);
    }

    /** @return array{array{id: int, account: int, name: string, isManager: bool, isFirst: bool}, Room|null} */
    private function find(User $user, int $group): array
    {
        return [$this->rooms->group($user, $group) ?? abort(404), Room::query()->where('group_id', $group)->first()];
    }

    /** @return array{array{id: int, account: int, name: string, isManager: bool, isFirst: bool}, Room} */
    private function live(User $user, int $group): array
    {
        [$mine, $room] = $this->find($user, $group);

        return [$mine, $room !== null && $room->isLive() ? $room : abort(404)];
    }

    /** @return array{array{id: int, account: int, name: string, isManager: bool, isFirst: bool}, Room} */
    private function inside(User $user, int $group): array
    {
        [$mine, $room] = $this->live($user, $group);
        $me = $room->person($user->id);

        return $me !== null && $me->removed_at === null ? [$mine, $room] : abort(403);
    }
}
