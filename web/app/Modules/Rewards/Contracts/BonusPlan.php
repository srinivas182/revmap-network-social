<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Contracts;

interface BonusPlan
{
    /**
     * How many cents of the social fee go to people who share. Null while rewards are off or no rule divides it.
     *
     * @param  int  $net  the social fee without GST
     * @param  int  $gross  the same with GST
     * @param  bool  $isExtra  an agent pays this on top, to raise the bonus
     * @param  int|null  $home  the home it is for, because its package may have its own percentage
     */
    public function raise(int $net, int $gross, ?string $address, bool $isExtra = false, ?int $home = null): ?int;

    /** The whole SNB of a home in cents, as if every day of its package were used. A card shows it growing by the day. */
    public function whole(int $home): int;
}
