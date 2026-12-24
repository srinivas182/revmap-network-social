<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;

/** The own CRM link of someone who left stops, so nothing arrives in their name any more. */
final class OnRoleChanged
{
    public function __construct(private readonly AgencyDirectory $directory) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency, 'status' => $status] = $event->payload;

        if ($status === 'ended' && $agency !== null && ! isset($this->directory->team($agency)[$person])) {
            Connection::query()->where(['agency_id' => $agency, 'user_id' => $person, 'is_on' => true])->get()->each(fn (Connection $one) => $one->pause('left'));
        }
    }
}
