<?php

declare(strict_types=1);

namespace App\Platform\Overview;

use App\Models\User;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\RoleContext;
use Illuminate\Contracts\Container\Container;

/** What waits for one person today, from every module. */
final readonly class Today
{
    public function __construct(private ModuleRegistry $modules, private Container $container) {}

    /** @return list<Panel> at most four, and none that has nothing to show */
    public function panels(User $user, RoleContext $role): array
    {
        $panels = [];

        foreach ($this->modules->all() as $module) {
            $source = $module->today() === null ? null : $this->container->make($module->today());
            $source instanceof ProvidesPanels && array_push($panels, ...$source->panels($user, $role));
        }

        $panels = array_filter($panels, fn (Panel $one): bool => ! $one->isEmpty());
        usort($panels, fn (Panel $a, Panel $b): int => $a->order <=> $b->order);

        return array_slice($panels, 0, 4);
    }

    /** @return array{kpis: list<Kpi>, tasks: list<Task>} the most urgent first */
    public function of(User $user, RoleContext $role): array
    {
        $kpis = [];
        $tasks = [];

        foreach ($this->modules->all() as $module) {
            if ($module->today() !== null) {
                $source = $this->container->make($module->today());
                array_push($kpis, ...$source->kpis($user, $role));
                array_push($tasks, ...$source->tasks($user, $role));
            }
        }

        usort($kpis, fn (Kpi $a, Kpi $b): int => $a->order <=> $b->order);
        usort($tasks, fn (Task $a, Task $b): int => $a->priority <=> $b->priority);

        return ['kpis' => $kpis, 'tasks' => $tasks];
    }
}
