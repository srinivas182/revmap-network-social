<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Live;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\Faces;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The rules of a group room. The managers of the group are its moderators. */
final readonly class Rooms
{
    /** What someone who reports a message can choose. */
    public const WHY = ['scam' => 'A payment trick or a scam', 'rude' => 'Rude or threatening', 'spam' => 'Spam', 'other' => 'Something else'];

    /** So many people reported it: it is hidden until somebody looked. */
    private const HIDES = 3;

    private const PAGE = 40;

    public function __construct(private GroupAccounts $groups, private Conversations $talks, private Live $live, private Notifier $notifier, private Faces $faces, private HomeLists $homes, private Audit $audit) {}

    /** @return list<array{id: int, account: int, name: string, isManager: bool, isFirst: bool}> groups of this person, with or without a room */
    public function groups(User $user): array
    {
        return $this->groups->of($user);
    }

    /** @return array{id: int, account: int, name: string, isManager: bool, isFirst: bool}|null */
    public function group(User $user, int $id): ?array
    {
        return array_values(array_filter($this->groups($user), fn (array $one): bool => $one['id'] === $id))[0] ?? null;
    }

    /** @return int new messages that this person did not see */
    public function unread(User $user): int
    {
        return (int) DB::table('room_people as p')->join('rooms as r', 'r.id', '=', 'p.room_id')->join('room_messages as m', 'm.room_id', '=', 'r.id')->where('p.user_id', $user->id)->whereNull('p.removed_at')->where('p.is_silent', false)->where('r.is_open', true)->whereNull('r.shut_at')->whereColumn('m.id', '>', 'p.read_to')->whereNull('m.removed_at')->where(fn ($any) => $any->whereNull('m.user_id')->orWhere('m.user_id', '<>', $user->id))->limit(100)->count();
    }

    public function enter(Room $room, User $user): void
    {
        $there = $room->person($user->id);
        $there !== null && $there->removed_at !== null && throw ValidationException::withMessages(['room' => 'A manager took you out of this room. Ask them, or SRE Support.']);
        DB::table('room_people')->insertOrIgnore(['room_id' => $room->id, 'user_id' => $user->id, 'joined_at' => now(), 'read_to' => 0]);
    }

    /** @throws ValidationException */
    public function write(Room $room, User $user, bool $isManager, string $words, string $key): Line
    {
        $refuse = fn (string $why): never => throw ValidationException::withMessages(['words' => $why]);
        $me = $room->person($user->id);
        $me !== null && $me->removed_at === null || $refuse('Join the room first.');
        $this->talks->mayWrite($user->id) || $refuse('You cannot write to others now. Ask SRE Support why.');
        ! $room->only_managers || $isManager || $refuse('Only the managers write here now.');
        $me->quiet_until === null || now()->gt($me->quiet_until) || $refuse('A manager asked you to wait. You can read, and write again later.');
        // A link that someone puts in front of a whole group is how a trick spreads. Our own homes and pages are fine.
        $isManager || ! self::leadsOut($words) || $refuse('Links to other websites are not possible here. Ask a manager to post it.');

        $line = DB::transaction(function () use ($room, $user, $words, $key): Line {
            $locked = Room::query()->whereKey($room->id)->lockForUpdate()->firstOrFail();
            $old = Line::query()->where(['room_id' => $room->id, 'user_id' => $user->id, 'key' => $key])->first();

            if ($old !== null) {
                return $old;
            }

            $line = Line::query()->create(['room_id' => $room->id, 'user_id' => $user->id, 'words' => $words, 'home_id' => self::homeIn($words), 'key' => $key, 'created_at' => now()]);
            $locked->update(['last_id' => $line->id]);
            $room->put($user->id, ['read_to' => $line->id]);

            return $line;
        });

        $line->wasRecentlyCreated && $this->tell($room, $user);

        return $line;
    }

    /** One sign until they look, on the site and the phone. No emails: a lively room would fill a mailbox. */
    private function tell(Room $room, User $by): void
    {
        $name = $this->name($room);

        foreach (DB::table('room_people')->where('room_id', $room->id)->whereNull('removed_at')->where('is_silent', false)->where('user_id', '<>', $by->id)->get(['user_id', 'read_to'])->chunk(200) as $some) {
            foreach (User::query()->whereKey($some->pluck('user_id'))->whereNull('suspended_at')->get() as $user) {
                $this->notifier->tell($user, new Alert(AlertKind::Chat, "room.{$room->id}.".$some->firstWhere('user_id', $user->id)?->read_to, "New in {$name}", "{$by->firstName()} wrote in the group room.", "/rooms/{$room->group_id}", isEmailed: true));
            }
        }

        $this->live->nudge($room->inside(), "room.{$room->id}");
    }

    public function name(Room $room): string
    {
        return $this->groups->named([$room->group_id])[$room->group_id] ?? 'A group';
    }

    public function seen(Room $room, User $user): void
    {
        DB::table('room_people')->where(['room_id' => $room->id, 'user_id' => $user->id])->where('read_to', '<', $room->last_id)->update(['read_to' => $room->last_id]);
        $this->notifier->seen($user->id, "room.{$room->id}.");
    }

    public function remove(Line $line, User $by, Room $room): void
    {
        $line->update(['removed_at' => now(), 'removed_by' => $by->id]);
        $room->pinned_id === $line->id && $room->update(['pinned_id' => null]);
        $line->user_id === $by->id || $this->audit->record('room.message-removed', "room:{$room->id}", after: ['message' => $line->id, 'by' => $by->id]);
        $this->live->nudge($room->inside(), "room.{$room->id}");
    }

    /** @return int how many people reported it by now */
    public function report(Line $line, User $user, string $why): int
    {
        DB::table('room_reports')->insertOrIgnore(['message_id' => $line->id, 'user_id' => $user->id, 'why' => $why, 'created_at' => now()]);

        return DB::table('room_reports')->where('message_id', $line->id)->whereNull('decided_at')->count();
    }

    public function nudge(Room $room): void
    {
        $this->live->nudge($room->inside(), "room.{$room->id}");
    }

    /**
     * @return array{lines: list<array<string, mixed>>, hasOlder: bool, pinned: array<string, mixed>|null}
     */
    public function lines(Room $room, User $user, bool $isManager, int $after = 0, ?int $before = null): array
    {
        $rows = Line::query()->where('room_id', $room->id)->when($after > 0, fn ($query) => $query->where('id', '>', $after))->when($before !== null, fn ($query) => $query->where('id', '<', $before))->with('user:id,name,last_role')->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $hasOlder = $after === 0 && $rows->count() > self::PAGE;
        $pinned = $room->pinned_id === null ? null : Line::query()->where('room_id', $room->id)->whereNull('removed_at')->with('user:id,name,last_role')->find($room->pinned_id);

        return ['lines' => $this->draw($rows->take(self::PAGE)->reverse()->values(), $user, $isManager), 'hasOlder' => $hasOlder, 'pinned' => $pinned === null ? null : $this->draw(collect([$pinned]), $user, $isManager)[0]];
    }

    /**
     * @param  Collection<int, Line>  $rows
     * @return list<array<string, mixed>>
     */
    private function draw(Collection $rows, User $user, bool $isManager): array
    {
        $faces = $this->faces->of(array_values($rows->pluck('user_id')->filter()->unique()->map(fn (mixed $id): int => (int) $id)->all()));
        $homes = $this->homes->some(array_values($rows->whereNull('removed_at')->pluck('home_id')->filter()->unique()->map(fn (mixed $id): int => (int) $id)->all()));
        $reports = DB::table('room_reports')->whereIn('message_id', $rows->pluck('id'))->whereNull('decided_at')->selectRaw('message_id, count(*) as total')->groupBy('message_id')->pluck('total', 'message_id');

        return array_values($rows->map(function (Line $one) use ($user, $isManager, $faces, $homes, $reports): array {
            // Someone they blocked is not heard here either.
            $isApart = $one->user_id !== $user->id && $this->talks->areApart($user->id, $one->user_id);
            $isHidden = (int) ($reports[$one->id] ?? 0) >= self::HIDES && ! $isManager;
            $state = $one->removed_at !== null ? 'gone' : ($isApart ? 'apart' : ($isHidden ? 'looked-at' : null));

            return [
                'id' => $one->id, 'key' => $one->key, 'isMine' => $one->user_id === $user->id, 'userId' => $one->user_id, 'who' => $isApart ? 'Someone you blocked' : ($one->user->name ?? 'Someone who left'), 'photo' => $isApart ? null : ($faces[$one->user_id]['photo'] ?? null), 'role' => $faces[$one->user_id]['role'] ?? 'buyer',
                'words' => $state === null ? $one->words : null, 'state' => $state, 'at' => $one->created_at->toIso8601String(), 'reports' => $isManager ? (int) ($reports[$one->id] ?? 0) : 0,
                'home' => $state !== null || $one->home_id === null ? null : (array_values(array_filter($homes, fn (array $home): bool => $home['id'] === $one->home_id))[0] ?? null),
            ];
        })->all());
    }

    private static function host(): string
    {
        return (string) parse_url(url('/'), PHP_URL_HOST);
    }

    public static function leadsOut(string $words): bool
    {
        preg_match_all('~(?:https?://|www\.)\S+|\b[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|info|biz|io|co|me|au|uk|ru|cn|xyz|top|shop|site|online|app|link|click|live|ly|gl|gg|to|cc|tk)(?:/\S*)?\b~i', Str::ascii($words), $found);

        foreach ($found[0] as $one) {
            $host = Str::lower((string) parse_url(Str::startsWith(Str::lower($one), 'http') ? $one : "https://{$one}", PHP_URL_HOST));

            if ($host !== self::host()) {
                return true;
            }
        }

        return false;
    }

    private static function homeIn(string $words): ?int
    {
        return preg_match('~'.preg_quote(self::host(), '~').'(?::\d+)?/property/(?:[a-z0-9-]*-)?(\d+)\b~i', $words, $part) === 1 ? (int) $part[1] : null;
    }
}
