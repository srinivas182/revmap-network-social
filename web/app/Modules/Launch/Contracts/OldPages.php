<?php

declare(strict_types=1);

namespace App\Modules\Launch\Contracts;

/** Addresses of the old website that look like ours. */
interface OldPages
{
    /** Where this old address leads now, or null when it was never one. */
    public function known(string $path): ?string;
}
