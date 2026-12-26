<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use App\Models\User;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** An agent with a room of their own, two calls ahead and some weeks behind. */
final readonly class MeetSamples implements AddsSamples, ProvidesSamples
{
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
        $agent = User::query()->where('email', 'agent'.Cast::DOMAIN)->first();

        if ($agent === null || Room::query()->where('user_id', $agent->id)->exists()) {
            return;
        }

        // The front page of Google Meet, so a tester never lands in the room of a stranger.
        DB::table('meet_links')->insertOrIgnore(['user_id' => $agent->id, 'link' => 'https://meet.google.com/landing', 'created_at' => now(), 'updated_at' => now()]);

        foreach ([[1, 'Visit by video: 3 Sample Street', 'Mia', null, null], [3, 'Call about selling', 'Daniel', null, null], [-2, 'Call about a home', 'Ella', 0, 1], [-5, 'Visit by video: 7 Test Avenue', 'Omar', 2, 0], [-9, 'Call about selling', 'Ruth', 1, 0], [-12, 'Visit by video: 5 Example Road', 'Leo', null, 0], [-20, 'Call about a home', 'Ava', 0, 0], [-33, 'Video call', null, 0, 0], [-40, 'Video call', null, 0, 0]] as $at => [$days, $about, $guest, $guestAt, $hostAt]) {
            $start = now('Australia/Melbourne')->addDays($days)->setTime(10 + $at % 6, 0)->utc()->toImmutable();
            Room::query()->create(['key' => "sample.{$at}", 'token' => Str::random(40), 'user_id' => $agent->id, 'about' => $about, 'guest' => $guest, 'starts_at' => $start, 'ends_at' => $start->addMinutes(30), 'zone' => 'Australia/Melbourne', 'service' => 'own', 'guest_at' => $guestAt === null ? null : $start->addMinutes($guestAt), 'host_at' => $hostAt === null ? null : $start->addMinutes($hostAt)]);
        }
    }
}
