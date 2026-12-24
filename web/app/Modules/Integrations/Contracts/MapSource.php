<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

interface MapSource
{
    /**
     * The map that is switched on, ready for the browser.
     *
     * @return array{style: string|array<string, mixed>, host: string, google: string|null}|null google is the session, when Google Maps is used
     */
    public function current(): ?array;
}
