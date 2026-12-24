<?php

declare(strict_types=1);

namespace App\Platform\Events;

/** Something that happened, told to other modules in plain data. */
interface DomainEvent
{
    /** Permanent name, such as "listing.published". */
    public static function name(): string;

    /** @return array<string, mixed> plain values only; no secrets */
    public function payload(): array;
}
