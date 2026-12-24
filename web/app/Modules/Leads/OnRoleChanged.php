<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;

/** The open leads of someone who left go to the person who takes over. */
final class OnRoleChanged
{
    public function __construct(private readonly AgencyDirectory $directory) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency, 'status' => $status] = $event->payload;

        if ($status !== 'ended' || $agency === null || isset($this->directory->team($agency)[$person])) {
            return;
        }

        $team = $this->directory->team($agency);
        $heir = isset($team[$event->payload['heir_id'] ?? 0]) ? $event->payload['heir_id'] : $this->directory->owner($agency);

        foreach (Lead::query()->where(['board' => Board::ofAgency($agency), 'agent_id' => $person])->whereNull('ended_at')->lazyById(100) as $lead) {
            $lead->update(['agent_id' => $heir]);
            $lead->note('given', $team[$heir] ?? 'the owner', null);
        }
    }
}
