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
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;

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
        return [
            new Feature('reports.on', 'Results for agencies', 'A page with real numbers for each agent and office. Needs Leads for the questions and reply times.'),
            new Feature('reports.make', 'Reports to share', 'Agents make a report for one home, a price or the team, as a link or a PDF.'),
        ];
    }

    public function settings(): array
    {
        return [new SettingDefinition('reports.share-days', 'Days that the link of a report works', 'After that the person sees that it ended.', 'integer', 90, ['min:1', 'max:365'], normal: [30, 180])];
    }

    public function menu(): array
    {
        return [new MenuItem('Reports', '/admin/reports', 'reports', 3, StaffArea::Money)];
    }

    public function menuFor(RoleContext $role): array
    {
        $on = fn (string $switch): bool => app(Features::class)->enabled($switch, auth()->user());

        if ($role->role === Role::Admin) {
            return $this->menu();
        }

        return ! in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) ? [] : [
            ...($on('reports.on') ? [new MenuItem('Business report', '/results', 'results', 22, permission: Permission::Reports)] : []), ...($on('reports.make') ? [new MenuItem('Reports', '/reports', 'reports', 23, permission: Permission::Reports)] : []),
        ];
    }

    public function help(): string
    {
        return TeamHelp::class;
    }
}
