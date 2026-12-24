<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final readonly class Nudge implements ShouldBroadcastNow
{
    public function __construct(private int $user, public string $what) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("person.{$this->user}");
    }

    public function broadcastAs(): string
    {
        return 'news';
    }
}
