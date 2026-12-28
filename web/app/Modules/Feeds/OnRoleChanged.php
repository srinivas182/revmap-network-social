<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;

/** The own CRM link of someone who left stops, so nothing arrives in their name any more. Someone who joins gets the homes that a CRM has in their name. */
final class OnRoleChanged
{
    public function __construct(private readonly AgencyDirectory $directory, private readonly Answers $answers) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $person, 'agency_id' => $agency, 'status' => $status] = $event->payload;

        if ($status === 'ended' && $agency !== null && ! isset($this->directory->team($agency)[$person])) {
            Connection::query()->where(['agency_id' => $agency, 'user_id' => $person, 'is_on' => true])->get()->each(fn (Connection $one) => $one->pause('left'));
        }

        if ($status === 'active' && $agency !== null && isset($this->directory->team($agency)[$person])) {
            $user = User::query()->find($person);
            $user === null || $this->answers->joined($user, $agency);
        }
    }
}
