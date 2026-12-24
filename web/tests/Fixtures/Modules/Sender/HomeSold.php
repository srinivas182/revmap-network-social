<?php

declare(strict_types=1);

namespace Tests\Fixtures\Modules\Sender;

use App\Platform\Events\DomainEvent;

final readonly class HomeSold implements DomainEvent
{
    public function __construct(public int $home) {}

    public static function name(): string
    {
        return 'home.sold';
    }

    public function payload(): array
    {
        return ['home' => $this->home];
    }
}
