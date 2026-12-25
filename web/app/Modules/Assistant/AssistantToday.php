<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\RoleContext;

/** Calls that people booked for today, with the time on the button. */
final class AssistantToday implements ProvidesToday
{
    public function __construct(private readonly Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        return [];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (! $this->features->enabled('assistant.calls', $user)) {
            return [];
        }

        return array_values(Call::query()->where(['agent_id' => $user->id, 'status' => 'booked'])->whereBetween('starts_at', [now()->subMinutes(Booker::MINUTES), now()->addHours(18)])->orderBy('starts_at')->limit(6)->get()
            ->map(fn (Call $one): Task => new Task("Call {$one->name} at {$one->starts_at->setTimezone($one->zone)->format('g:i a')}", "{$one->about}. Booked with Ask SRE", 'Open', $one->lead_id === null ? '/my-assistant' : "/leads/{$one->lead_id}", 'warn', 1))->all());
    }
}
