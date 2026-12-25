<?php

declare(strict_types=1);

namespace App\Modules\Access\Contracts;

/** How well the SRE team protects its accounts. */
interface TeamProtection
{
    /** @return list<array{id: int, name: string, ways: list<string>, strong: bool, seenAt: string|null}> the weakest first */
    public function team(): array;
}
