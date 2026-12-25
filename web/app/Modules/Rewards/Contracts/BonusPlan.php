<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Contracts;

interface BonusPlan
{
    /** How many cents the bonus for sharers goes up when this much more is paid for it, without GST. Null while rewards are off or no rule divides it. */
    public function raise(int $cents, ?string $address): ?int;
}
