<?php

declare(strict_types=1);

namespace App\Modules\Meet\Contracts;

use Carbon\CarbonImmutable;

/** A video room for one booked time. People only ever get our own link, so it stays the same when the room changes. */
interface VideoRooms
{
    /** May someone choose video here? For nobody in particular it is about SRE itself. */
    public function offers(?int $userId): bool;

    /**
     * Opens the room, or moves it to another time.
     *
     * @param  string  $key  one for each booking, such as call.12
     * @param  string  $about  what it is about, without the name of the guest
     * @return string our link to the room
     */
    public function open(string $key, ?int $userId, string $about, string $guest, CarbonImmutable $start, CarbonImmutable $end, string $zone): string;

    /** Our link, while the room is on. */
    public function link(string $key): ?string;

    public function close(string $key): void;
}
