<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** The only way another module may read the keys of an outside service. */
interface Credentials
{
    /** @return array<string, string>|null null when the service is off or not set up */
    public function for(string $service): ?array;
}
