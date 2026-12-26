<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;

/** Someone left the agency: the open tasks of the team go to the person who takes over. Their own tasks stay their own. */
final readonly class OnRoleChanged
{
    public function __construct(private AgencyDirectory $directory) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency, 'status' => $status] = $event->payload;

        if ($status !== 'ended' || $agency === null || isset($this->directory->everyone($agency)[$person])) {
            return;
        }

        $heir = $event->payload['heir_id'] ?? null;
        $heir = $heir !== null && isset($this->directory->everyone($agency)[$heir]) ? $heir : $this->directory->owner($agency);
        $heir === null || Job::query()->where(['for_user_id' => $person, 'agency_id' => $agency, 'kind' => 'team'])->whereNull('done_at')->update(['for_user_id' => $heir]);
    }
}
