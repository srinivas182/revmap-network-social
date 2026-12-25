<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Events\DomainEvent;

final readonly class IdeaCame implements DomainEvent
{
    public function __construct(public int $ideaId) {}

    public static function name(): string
    {
        return 'idea.came';
    }

    public function payload(): array
    {
        return ['idea_id' => $this->ideaId];
    }
}
