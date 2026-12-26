<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Platform\Events\DomainEvent;

/** Someone got news under the bell. Every kind of news of the platform comes by here once, for the person it is for. */
final readonly class Told implements DomainEvent
{
    public function __construct(private int $userId, private string $kind, private string $key, private string $title, private string $link) {}

    public static function name(): string
    {
        return 'alert.told';
    }

    public function payload(): array
    {
        return ['user_id' => $this->userId, 'kind' => $this->kind, 'key' => $this->key, 'title' => $this->title, 'link' => $this->link];
    }
}
