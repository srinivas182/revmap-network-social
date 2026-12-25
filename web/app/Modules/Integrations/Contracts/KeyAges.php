<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

use Carbon\CarbonImmutable;

/** How old the saved keys of outside services are. Never the keys themselves. */
interface KeyAges
{
    /** @return list<array{name: string, href: string, since: CarbonImmutable}> the oldest first, only services that are on */
    public function ages(): array;
}
