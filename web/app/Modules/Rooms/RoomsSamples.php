<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** The room of the made-up surf club, with a talk to look at. */
final class RoomsSamples implements AddsSamples, ProvidesSamples
{
    private const TALK = [
        ['community', 'Welcome, everyone. This is our own room. The next beach clean is on Sunday at 9. Bring gloves.', 52], ['buyer', 'I am in. Can I bring my two kids?', 50], ['community', 'Of course. We have small gloves too.', 49], ['socialiser', 'I shared three homes for the club this week. One of them had 40 visitors.', 27],
        ['helper', 'Great work, Jack. How did you do it?', 26], ['socialiser', 'I put them in our street group and wrote one line about the boat. That was all.', 25], ['buyer', 'Good idea, I try that tonight.', 5], ['helper', 'We are at almost half of the new rescue boat. Thank you all.', 2],
    ];

    public function __construct(private readonly GroupAccounts $groups) {}

    public function order(): int
    {
        return 97;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $manager = User::query()->where('email', 'community'.Cast::DOMAIN)->first();
        $group = $manager === null ? null : ($this->groups->of($manager)[0]['id'] ?? null);

        if ($group === null || Room::query()->where('group_id', $group)->exists()) {
            return;
        }

        $people = User::query()->whereIn('email', array_map(fn (string $key): string => $key.Cast::DOMAIN, ['community', 'helper', 'buyer', 'socialiser']))->pluck('id', 'email');
        $room = Room::query()->create(['group_id' => $group, 'opened_by' => $people['community'.Cast::DOMAIN] ?? null]);
        $first = null;

        foreach ($people as $id) {
            DB::table('room_people')->insert(['room_id' => $room->id, 'user_id' => $id, 'joined_at' => now()->subDays(3)]);
        }

        foreach (self::TALK as $at => [$key, $words, $hours]) {
            $line = Line::query()->create(['room_id' => $room->id, 'user_id' => $people[$key.Cast::DOMAIN] ?? null, 'words' => $words, 'key' => "sample-{$at}", 'created_at' => now()->subHours($hours)]);
            $first ??= $line->id;
            $room->update(['last_id' => $line->id, 'pinned_id' => $first]);
        }
    }
}
