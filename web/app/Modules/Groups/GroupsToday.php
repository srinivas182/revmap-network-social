<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Support\Cents;

/** A yes that a group waits for stands on the first page of its managers. */
final readonly class GroupsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private Features $features, private Ledger $ledger, private ShareTrail $trail) {}

    public function kpis(User $user, RoleContext $role): array
    {
        $group = $this->first($user, $role);

        if ($group === null) {
            return [];
        }

        $sums = $this->ledger->of($group->account_id);

        return [
            new Kpi('Raised', Cents::show($this->ledger->earned($group->account_id)), $group->name, 'good', "/group?id={$group->id}", order: 1),
            new Kpi('Ready for the bank', Cents::show($sums['ready']), Cents::show($sums['pending'] + $sums['check']).' pending', 'plain', "/group?id={$group->id}", order: 2),
            new Kpi('Supporters', number_format($group->people()->where(['role' => 'supporter', 'status' => 'active'])->count()), 'Share for you', 'plain', "/group?id={$group->id}", order: 3),
        ];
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

    public function panels(User $user, RoleContext $role): array
    {
        $group = $this->first($user, $role);

        if ($group === null) {
            return [];
        }

        $numbers = $this->trail->numbers($group->account_id);
        $goal = (int) ($group->page['goal'] ?? 0);

        return [
            ...($goal === 0 ? [] : [new Panel('How close you are to your goal', 'goal', [['label' => 'Raised', 'value' => $this->ledger->earned($group->account_id)], ['label' => $group->page['aim'] ?? 'Your goal', 'value' => $goal]], action: 'My group', href: "/group?id={$group->id}", isMoney: true, order: 5)]),
            new Panel('People who came to your page', 'columns', Panel::days($numbers['days']), note: 'last 28 days', action: 'My group', href: "/group?id={$group->id}", order: 6),
        ];
    }

    private function first(User $user, RoleContext $role): ?Group
    {
        return $role->role === Role::Community && $this->features->enabled('module.groups', $user) ? Person::query()->with('group')->where(['user_id' => $user->id, 'role' => 'manager', 'status' => 'active'])->orderBy('id')->first()?->group : null;
    }
}
