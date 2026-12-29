<?php

declare(strict_types=1);

namespace App\Modules\Overview;

use App\Platform\Audit\AuditEntry;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Task;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\StaffArea;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final class OverviewController
{
    public function __construct(private readonly CurrentRole $current) {}

    public function __invoke(ModuleRegistry $modules, Features $features, Container $container): Response
    {
        $kpis = [];
        $tasks = [];

        foreach ($modules->all() as $module) {
            // A part that is switched off has no page to open, so no number either.
            if ($module->overview() !== null && ($module->isCore() || $features->audience($module->switchKey()) !== Audience::Off)) {
                $source = $container->make($module->overview());
                array_push($kpis, ...$source->kpis());
                array_push($tasks, ...$source->tasks());
            }
        }

        // Numbers and jobs of a part that someone may not open are not for them.
        $may = fn (Kpi|Task $one): bool => $one->href === null || $this->may($one->href);
        $kpis = array_values(array_filter($kpis, $may));
        $tasks = array_values(array_filter($tasks, $may));
        usort($kpis, fn (Kpi $a, Kpi $b): int => $a->order <=> $b->order);
        usort($tasks, fn (Task $a, Task $b): int => $a->priority <=> $b->priority);

        $audiences = array_count_values(array_map(
            fn (string $key): string => $features->audience($key)->value,
            array_keys($features->definitions()),
        ));

        return Inertia::render('overview/index', [
            'kpis' => $kpis,
            'tasks' => array_slice($tasks, 0, 6),
            'switches' => $audiences, 'mayAll' => $this->may('/admin/activity') && $this->may('/admin/modules'),
            'changes' => $this->changesByDay(),
            'recent' => ! $this->may('/admin/activity') ? [] : AuditEntry::query()->with('user:id,name')->latest('id')->limit(6)->get()->map(fn (AuditEntry $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at->toIso8601String(),
                'who' => $entry->user->name ?? 'System',
                'action' => $entry->action,
                'subject' => $entry->subject,
            ]),
        ]);
    }

    /** The page itself says who may open it, so this can never differ from it. */
    private function may(string $path): bool
    {
        foreach (Route::getRoutes()->match(Request::create($path))->gatherMiddleware() as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'staff:')) {
                return $this->current->get()?->can(StaffArea::from(substr($rule, 6))) === true;
            }
        }

        return true;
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
