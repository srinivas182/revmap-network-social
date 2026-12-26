<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Contracts;

interface MayEarn
{
    /** Whether a rule that runs now can pay someone who shares this page. Null asks about any page. */
    public function by(?string $path): bool;
}
