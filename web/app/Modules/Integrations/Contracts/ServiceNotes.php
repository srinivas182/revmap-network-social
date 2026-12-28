<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** Lets the module that uses a service say how it is going, on that service's own page. */
interface ServiceNotes
{
    public function write(string $service, string $note): void;

    public function has(string $service): bool;
}
