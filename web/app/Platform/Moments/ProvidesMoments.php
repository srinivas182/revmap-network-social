<?php

declare(strict_types=1);

namespace App\Platform\Moments;

use Carbon\CarbonImmutable;
use Closure;

/** A part of the platform that knows when a campaign fits someone. It gives only people who may get such an email. */
interface ProvidesMoments
{
    /** @return list<string> the campaigns that it knows about */
    public function campaigns(): array;

    /** How many people could get it one day. */
    public function reach(string $campaign, Owner $owner): int;

    /** @return iterable<Moment> for whom this is the day */
    public function due(string $campaign, Owner $owner, CarbonImmutable $day): iterable;

    /** It went out. */
    public function sent(string $campaign, Moment $moment): void;

    /**
     * Someone wants no campaigns from them any more. We keep only a mark of the address, so this tells who it is.
     *
     * @param  Closure(string): bool  $isThem  for an email address
     */
    public function stopped(Owner $owner, Closure $isThem): void;
}
