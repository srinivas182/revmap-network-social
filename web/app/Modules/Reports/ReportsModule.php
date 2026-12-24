<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

final class ReportsModule extends Module
{
    public function key(): string
    {
        return 'reports';
    }

    public function name(): string
    {
        return 'Results';
    }

    public function description(): string
    {
        return 'What an agency lists, answers and sells, for each agent and office. Every number opens the records behind it.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [new Feature('reports.on', 'Results for agencies', 'A page with real numbers for each agent and office. Needs Leads for the questions and reply times.')];
    }

    public function menuFor(RoleContext $role): array
    {
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && app(Features::class)->enabled('reports.on', auth()->user()) ? [new MenuItem('Results', '/results', 'results', 22, permission: Permission::Reports)] : [];
    }
}
