<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;

/** Whoever joins or leaves a pilot agency joins or leaves the pilot. */
final readonly class OnRoleChanged
{
    public function __construct(private Pilot $pilot, private AgencyDirectory $directory) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency] = $event->payload;

        if ($agency === null || $this->pilot->of((int) $agency) === null) {
            return;
        }

        isset($this->directory->everyone((int) $agency)[$person]) ? $this->pilot->mark((int) $agency) : $this->pilot->unmark([(int) $person]);
    }
}
