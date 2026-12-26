<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Nobody waits for Zoom or Google while they book. */
final class MakeRoom implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 40;

    /** @var list<int> */
    public array $backoff = [20, 120, 600];

    public function __construct(public readonly int $room) {}

    public function handle(Rooms $rooms): void
    {
        $room = Room::query()->find($this->room);
        $room === null || $rooms->make($room);
    }
}
