<?php

declare(strict_types=1);

namespace App\Modules\Overview;

use App\Platform\Audit\AuditEntry;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Task;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class OverviewController
{
    public function __invoke(ModuleRegistry $modules, Features $features, Container $container): Response
    {
        $kpis = [];
        $tasks = [];

        foreach ($modules->all() as $module) {
            if ($module->overview() !== null) {
                $source = $container->make($module->overview());
                array_push($kpis, ...$source->kpis());
                array_push($tasks, ...$source->tasks());
            }
        }

        usort($kpis, fn (Kpi $a, Kpi $b): int => $a->order <=> $b->order);
        usort($tasks, fn (Task $a, Task $b): int => $a->priority <=> $b->priority);

        $audiences = array_count_values(array_map(
            fn (string $key): string => $features->audience($key)->value,
            array_keys($features->definitions()),
        ));

        return Inertia::render('overview/index', [
            'kpis' => $kpis,
            'tasks' => array_slice($tasks, 0, 6),
            'switches' => $audiences,
            'changes' => $this->changesByDay(),
            'recent' => AuditEntry::query()->with('user:id,name')->latest('id')->limit(6)->get()->map(fn (AuditEntry $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at->toIso8601String(),
                'who' => $entry->user->name ?? 'System',
                'action' => $entry->action,
                'subject' => $entry->subject,
            ]),
        ]);
    }

    /** @return list<array{at: string, total: int}> 14 days, oldest first */
    private function changesByDay(): array
    {
        $rows = DB::table('audit_log')
            ->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->selectRaw("(created_at at time zone 'UTC')::date as day, count(*) as total")
            ->groupBy('day')
            ->pluck('total', 'day');

        return array_map(function (int $ago) use ($rows): array {
            $day = now()->subDays($ago)->toDateString();

            return ['at' => $day, 'total' => (int) ($rows[$day] ?? 0)];
        }, range(13, 0));
    }
}
