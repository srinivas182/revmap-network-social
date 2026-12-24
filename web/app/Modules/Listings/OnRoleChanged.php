<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;

/** When someone leaves an agency, no home is left without an agent. Homes they sold stay theirs, so past numbers stay right. */
final class OnRoleChanged
{
    public function __construct(private readonly Listings $listings, private readonly AgencyDirectory $directory) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency, 'status' => $status] = $event->payload;

        // Someone with a second role in the same agency has not left it.
        if ($status !== 'ended' || $agency === null || isset($this->directory->team($agency)[$person])) {
            return;
        }

        $heir = isset($this->directory->team($agency)[$event->payload['heir_id'] ?? 0]) ? $event->payload['heir_id'] : $this->directory->owner($agency);

        foreach (Listing::query()->where(['agency_id' => $agency, 'agent_id' => $person])->where('status', '<>', Status::Sold->value)->lazyById(100) as $home) {
            $this->listings->save($home, ['agent_id' => $heir], null, 'team');
        }
    }
}
