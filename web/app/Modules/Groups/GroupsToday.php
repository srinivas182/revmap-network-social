<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\RoleContext;

/** A yes that a group waits for stands on the first page of its managers. */
final readonly class GroupsToday implements ProvidesToday
{
    public function __construct(private Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        return [];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (! $this->features->enabled('module.groups', $user)) {
            return [];
        }

        $managed = Person::query()->with('group')->where(['user_id' => $user->id, 'role' => 'manager', 'status' => 'active'])->get();
        $asks = Ask::query()->whereIn('group_id', $managed->pluck('group_id'))->where('status', 'waiting')->where('asked_by', '<>', $user->id)->orderBy('id')->limit(5)->get();
        $tasks = array_values($asks->map(fn (Ask $one): Task => new Task(($managed->firstWhere('group_id', $one->group_id)->group->name ?? 'Your group').' needs your yes', $one->words, 'Look', "/group?id={$one->group_id}", 'warn', 1))->all());

        foreach ($managed as $one) {
            $one->group->page === null && $one->group->sent_at === null && $tasks[] = new Task("Make the page of {$one->group->name}", 'Tell people what you raise money for.', 'Start', "/group?id={$one->group_id}", 'plain', 3);
        }

        return $tasks;
    }
}
