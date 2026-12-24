<?php

declare(strict_types=1);

namespace App\Platform\Work;

use App\Models\User;

/** A change that a second person at SRE must agree to. */
interface SensitiveChange
{
    /**
     * Does it now. It checks everything again, because days may have passed.
     *
     * @param  array<string, mixed>  $data
     * @return string what happened, in one line
     */
    public function apply(array $data, User $asker): string;
}
