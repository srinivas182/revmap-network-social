<?php

declare(strict_types=1);

namespace App\Platform\Moments;

use Carbon\CarbonImmutable;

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

    /** This person wants no campaigns from them any more. */
    public function stopped(Owner $owner, string $email): void;
}
