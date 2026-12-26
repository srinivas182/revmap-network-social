<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Modules\Tasks\Contracts\TaskBook;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\RoleContext;
use Illuminate\Console\Scheduling\Schedule;

final class TasksModule extends Module
{
    public function key(): string
    {
        return 'tasks';
    }

    public function name(): string
    {
        return 'Tasks';
    }

    public function description(): string
    {
        return 'Own tasks for everyone. An agency gives tasks to its team, an agent to their sellers and buyers, and HQ to its staff.';
    }

    public function skills(): string
    {
        return TaskSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        return [new MenuItem('My tasks', '/tasks', 'tasks', 12)];
    }

    public function bindings(): array
    {
        return [TaskBook::class => Book::class];
    }

    public function listeners(): array
    {
        return ['people.role-changed' => [OnRoleChanged::class]];
    }

    public function commands(): array
    {
        return [Morning::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('tasks:morning')->timezone('Australia/Melbourne')->dailyAt('07:30')->onOneServer();
    }

    public function today(): string
    {
        return TasksToday::class;
    }

    public function overview(): string
    {
        return TasksOverview::class;
    }

    public function help(): string
    {
        return TasksHelp::class;
    }

    public function samples(): string
    {
        return TasksSamples::class;
    }
}
