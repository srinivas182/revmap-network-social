<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\RoleContext;

/** From 3 pm a pilot agency is asked how the day was. */
final readonly class PilotToday implements ProvidesToday
{
    public function __construct(private Pilot $pilot, private Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        return [];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (now(Pilot::ZONE)->hour < 15 || ! $this->features->enabled('launch.pilot', $user) || ! in_array($role->role, PilotController::ROLES, true) || ($mine = $this->pilot->of($role->agencyId)) === null || $mine->starts_on > Pilot::today() || PilotDay::query()->where(['user_id' => $user->id, 'day' => Pilot::today()])->exists()) {
            return [];
        }

        return [new Task('How was today?', 'Ten seconds. Someone at SRE reads it tomorrow morning.', 'Tell us', '/pilot', 'info', 5)];
    }
}
