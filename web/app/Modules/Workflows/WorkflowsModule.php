<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Console\Scheduling\Schedule;

final class WorkflowsModule extends Module
{
    public function key(): string
    {
        return 'workflows';
    }

    public function name(): string
    {
        return 'Workflows';
    }

    public function description(): string
    {
        return 'When this happens, do that. Everyone builds their own, by hand or in plain words, inside what their role may do.';
    }

    public function skills(): string
    {
        return WorkflowSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        // The page opens once SRE said yes to the role. Until then it is not in the menu.
        return $role->status === 'active' || $role->role === Role::Admin ? [new MenuItem('Workflows', '/workflows', 'workflows', 13)] : [];
    }

    public function listeners(): array
    {
        return ['alert.told' => [OnTold::class], 'people.role-changed' => [OnPlatform::class], 'listing.changed' => [OnPlatform::class], 'billing.paid' => [OnPlatform::class], 'idea.came' => [OnPlatform::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [Tick::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('workflows:tick')->everyMinute()->withoutOverlapping(5)->onOneServer();
    }

    public function overview(): string
    {
        return WorkflowsOverview::class;
    }

    public function samples(): string
    {
        return WorkflowsSamples::class;
    }
}
