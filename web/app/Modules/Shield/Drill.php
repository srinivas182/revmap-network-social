<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Modules\Shield\Contracts\Sign;

/** A made-up attack, to see that the alert really comes. It uses addresses that belong to nobody, and touches no account. */
final class Drill
{
    public function __construct(private readonly Log $log) {}

    public function run(): void
    {
        // One address tries twelve accounts.
        foreach (range(1, 12) as $one) {
            $this->log->keep(Sign::Wrong, '192.0.2.10', "practice{$one}@example.invalid", null, isDrill: true);
        }

        // And one account is tried from five addresses.
        foreach (range(1, 25) as $one) {
            $this->log->keep(Sign::Wrong, '198.51.100.'.($one % 5 + 1), 'practice@example.invalid', null, isDrill: true);
        }
    }
}
