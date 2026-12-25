<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Events\DomainEvent;

/** Something was bought and paid for. The module that sold it now does its part. */
final readonly class Paid implements DomainEvent
{
    /** @param list<array{product: int|null, name: string, subject: int|null, credits: int, days: int, early: bool}> $lines */
    public function __construct(public int $billId, public Kind $kind, public ?int $agencyId, public ?int $userId, public ?int $by, public array $lines) {}

    public static function name(): string
    {
        return 'billing.paid';
    }

    public function payload(): array
    {
        return ['bill' => $this->billId, 'kind' => $this->kind->value, 'agency_id' => $this->agencyId, 'user_id' => $this->userId, 'by' => $this->by, 'lines' => $this->lines];
    }
}
