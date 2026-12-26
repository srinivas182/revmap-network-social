<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Platform\Features\Features;
use App\Platform\Support\ServiceTokens;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class Rooms implements VideoRooms
{
    /** In this order. Google lets many rooms run together; one Zoom host can run only one. */
    private const SERVICES = ['google-meet', 'zoom'];

    public function __construct(private Credentials $credentials, private Features $features) {}

    public function offers(?int $userId): bool
    {
        return $this->features->enabled('module.meet', auth()->user()) && (($userId !== null && $this->own($userId) !== null) || $this->services() !== []);
    }

    public function open(string $key, ?int $userId, string $about, string $guest, CarbonImmutable $start, CarbonImmutable $end, string $zone): string
    {
        $room = Room::query()->firstOrNew(['key' => $key], ['token' => Str::random(40)]);
        $room->fill(['user_id' => $userId, 'about' => mb_substr($about, 0, 200), 'guest' => mb_substr($guest, 0, 80), 'starts_at' => $start, 'ends_at' => $end, 'zone' => $zone, 'is_on' => true]);
        // Another time may need another host, so a Zoom room is made again.
        $room->exists && $room->service === 'zoom' && $room->isDirty('starts_at') && $room->fill(['service' => null, 'link' => null, 'host' => null, 'outside_id' => null]);
        $room->save();
        MakeRoom::dispatch($room->id)->afterCommit();

        return $room->page();
    }

    public function link(string $key): ?string
    {
        return Room::query()->where(['key' => $key, 'is_on' => true])->first()?->page();
    }

    public function close(string $key): void
    {
        Room::query()->where('key', $key)->update(['is_on' => false, 'updated_at' => now()]);
    }

    /** The address behind our link. Someone's own room is read each time, so a new one works at once. */
    public function address(Room $room): ?string
    {
        return ($room->user_id === null ? null : $this->own($room->user_id)) ?? $room->link;
    }

    public function own(int $userId): ?string
    {
        return DB::table('meet_links')->where('user_id', $userId)->value('link');
    }

    /** @return list<string> the services that are on */
    public function services(): array
    {
        return array_values(array_filter(self::SERVICES, fn (string $one): bool => $this->credentials->for($one) !== null));
    }

    public function make(Room $room): void
    {
        if (! $room->is_on || $room->link !== null || $room->ends_at->isPast()) {
            return;
        }

        if ($room->user_id !== null && $this->own($room->user_id) !== null) {
            $room->update(['service' => 'own']);

            return;
        }

        $made = match ($this->services()[0] ?? null) {
            'google-meet' => $this->google(),
            'zoom' => $this->zoom($room),
            default => null,
        };
        $made === null || $room->update($made);
    }

    /** @return array{service: string, link: string, outside_id: string} */
    private function google(): array
    {
        $token = ServiceTokens::google($this->credentials->for('google-meet') ?? [])?->throw()->json('access_token');
        $space = Http::timeout(10)->connectTimeout(5)->acceptJson()->withToken((string) $token)->post('https://meet.googleapis.com/v2/spaces', ['config' => ['accessType' => 'OPEN', 'entryPointAccess' => 'ALL']])->throw();

        return ['service' => 'google-meet', 'link' => $this->address_of($space->json('meetingUri'), 'meet.google.com'), 'outside_id' => mb_substr((string) $space->json('name'), 0, 100)];
    }

    /** @return array{service: string, link: string, outside_id: string, host: string}|null null when every host is busy then */
    private function zoom(Room $room): ?array
    {
        $keys = $this->credentials->for('zoom') ?? [];

        return DB::transaction(function () use ($room, $keys): ?array {
            DB::select("select pg_advisory_xact_lock(hashtext('meet.zoom'))");
            $busy = Room::query()->where(['service' => 'zoom', 'is_on' => true])->whereKeyNot($room->id)->where('starts_at', '<', $room->ends_at)->where('ends_at', '>', $room->starts_at)->pluck('host')->all();
            $free = array_values(array_diff(array_map(trim(...), explode(',', $keys['hosts'] ?? '')), $busy, ['']));

            if ($free === []) {
                return null;
            }

            $meeting = Http::timeout(10)->connectTimeout(5)->acceptJson()->withToken((string) ServiceTokens::zoom($keys)->throw()->json('access_token'))->post('https://api.zoom.us/v2/users/'.rawurlencode($free[0]).'/meetings', [
                'topic' => $room->about, 'type' => 2, 'start_time' => $room->starts_at->utc()->format('Y-m-d\TH:i:s\Z'), 'duration' => (int) $room->starts_at->diffInMinutes($room->ends_at),
                // Nobody from SRE is there to let people in.
                'settings' => ['join_before_host' => true, 'jbh_time' => 0, 'waiting_room' => false],
            ])->throw();

            return ['service' => 'zoom', 'link' => $this->address_of($meeting->json('join_url'), 'zoom.us'), 'outside_id' => (string) $meeting->json('id'), 'host' => $free[0]];
        });
    }

    private function address_of(mixed $link, string $home): string
    {
        return is_string($link) && VideoLink::isAt($link, [$home]) ? $link : throw new RuntimeException("The answer of {$home} has no room in it.");
    }
}
