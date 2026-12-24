<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use App\Platform\Events\DomainEvent;

final readonly class IntegrationSwitched implements DomainEvent
{
    public function __construct(public string $service, public bool $on) {}

    public static function name(): string
    {
        return 'integration.switched';
    }

    public function payload(): array
    {
        return ['service' => $this->service, 'on' => $this->on];
    }
}
