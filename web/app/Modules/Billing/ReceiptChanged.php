<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Events\DomainEvent;

/** Money that came in went back, or a bank asks for it back, or that ended. */
final readonly class ReceiptChanged implements DomainEvent
{
    public function __construct(public int $billId) {}

    public static function name(): string
    {
        return 'billing.changed';
    }

    public function payload(): array
    {
        return ['bill' => $this->billId];
    }
}
