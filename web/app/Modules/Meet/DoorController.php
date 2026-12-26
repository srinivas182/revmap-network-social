<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use App\Models\User;
use App\Modules\People\Contracts\PublicPeople;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Our own door in front of each room: when it is, how to come in, and what to do when it does not work. */
final readonly class DoorController
{
    public function __construct(private Rooms $rooms, private PublicPeople $people) {}

    public function show(#[CurrentUser] ?User $user, string $token): Response
    {
        $room = $this->room($token);
        $isHost = $user !== null && $user->id === $room->user_id;
        $agent = $room->user_id === null ? null : ($this->people->agents([$room->user_id])[$room->user_id] ?? null);

        return Inertia::render('meet/door', ['room' => [
            'token' => $room->token, 'state' => $room->state(), 'about' => $room->about, 'with' => $isHost ? $room->guest : ($agent['name'] ?? ($room->user_id === null ? 'Social Real Estate' : 'the agent')), 'photo' => $isHost ? null : ($agent['photo'] ?? null), 'phone' => $isHost ? null : ($agent['phone'] ?? null),
            'start' => $room->starts_at->toIso8601String(), 'end' => $room->ends_at->toIso8601String(), 'zone' => $room->zone, 'isHost' => $isHost, 'isReady' => $this->rooms->address($room) !== null, 'isThere' => ($isHost ? $room->guest_at : $room->host_at) !== null,
        ]]);
    }

    public function join(#[CurrentUser] ?User $user, string $token): RedirectResponse
    {
        $room = $this->room($token);

        if ($room->state() !== 'open') {
            return redirect("/meet/{$token}");
        }

        if (($address = $this->rooms->address($room)) === null) {
            // The service did not answer before. One more try, now that someone stands at the door.
            try {
                $this->rooms->make($room);
            } catch (Throwable $error) {
                report($error);
            }

            $address = $this->rooms->address($room);
        }

        if ($address === null) {
            return redirect("/meet/{$token}")->with('message', 'The video room did not open. Please call by phone.');
        }

        $seen = $user !== null && $user->id === $room->user_id ? 'host_at' : 'guest_at';
        $room->{$seen} === null && $room->update([$seen => now()]);

        return redirect()->away($address);
    }

    private function room(string $token): Room
    {
        return Room::query()->where('token', $token)->firstOrFail();
    }
}
