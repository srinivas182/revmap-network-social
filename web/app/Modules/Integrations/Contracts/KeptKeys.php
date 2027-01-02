<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** For what was stored at a service before someone switched it off: a file there must still open. */
interface KeptKeys
{
    /** @return array<string, string>|null the saved keys, also while the service is off */
    public function kept(string $service): ?array;
}
