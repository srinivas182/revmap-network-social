<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Events\DomainEvent;

/** An order was left without paying, so what it held is free again. */
final readonly class Dropped implements DomainEvent
{
    /** @param list<int> $subjects */
    public function __construct(public Kind $kind, public array $subjects) {}

    public static function name(): string
    {
        return 'billing.dropped';
    }

    public function payload(): array
    {
        return ['kind' => $this->kind->value, 'subjects' => $this->subjects];
    }
}
