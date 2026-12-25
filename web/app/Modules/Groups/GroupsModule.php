<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Modules\Groups\Contracts\GroupAccounts;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Inertia\Inertia;

final class GroupsModule extends Module
{
    public function key(): string
    {
        return 'groups';
    }

    public function name(): string
    {
        return 'Community groups';
    }

    public function description(): string
    {
        return 'Clubs, schools and charities with a public page, supporters who share for them, and money that needs two managers.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('groups.hours', 'Hours to look at a group page', 'Then it is late in the list of SRE.', 'integer', 24, ['min:1', 'max:240']),
            new SettingDefinition('groups.manager-days', 'Days before a new manager can agree', 'So nobody adds a second name of their own and moves money the same day.', 'integer', 3, ['min:0', 'max:30'], isSensitive: true, normal: [1, 14]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        $isManager = $role->role === Role::Community || app(GroupAccounts::class)->managed((int) auth()->id()) !== [];

        return $role->role === Role::Admin ? [new MenuItem('Groups', '/admin/groups', 'groups', 16, StaffArea::People)] : ($isManager ? [new MenuItem('My group', '/group', 'groups', 10)] : []);
    }

    public function boot(): void
    {
        Inertia::share('clubs', fn (): bool => app(Features::class)->enabled('module.groups', auth()->user()));
    }

    public function bindings(): array
    {
        return [GroupAccounts::class => Accounts::class];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function work(): string
    {
        return GroupsWork::class;
    }

    public function today(): string
    {
        return GroupsToday::class;
    }

    public function answers(): string
    {
        return GroupAnswers::class;
    }
}
