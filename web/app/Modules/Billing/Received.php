<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Events\DomainEvent;

/** Money came in, also for a later payment or a monthly bill. */
final readonly class Received implements DomainEvent
{
    public function __construct(public int $billId) {}

    public static function name(): string
    {
        return 'billing.received';
    }

    public function payload(): array
    {
        return ['bill' => $this->billId];
    }
}
