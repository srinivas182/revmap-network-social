<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Groups\Contracts\HomeGifts;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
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

    public function features(): array
    {
        return [new Feature('groups.gifts', 'A sold home helps a group', 'The seller picks a group, and SRE gives it a sum from its own part when the home is sold. Needs the name of a lawyer in the settings.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('groups.gift', 'What SRE gives for each sold home, in dollars', 'For every package that has no sum of its own. A home that is for sale keeps the sum its seller saw.', 'integer', 50, ['min:0', 'max:5000'], isSensitive: true, normal: [0, 500]),
            new SettingDefinition('groups.gift-most', 'Never more than this percent of what SRE keeps from the home', 'So a home that sells fast, and pays less, does not cost more than it brings.', 'integer', 25, ['min:1', 'max:100'], isSensitive: true, normal: [5, 50]),
            new SettingDefinition('groups.gift-days', 'Days after the sale before the group gets it', 'Time to see that the sale is real.', 'integer', 14, ['min:0', 'max:120'], isSensitive: true, normal: [7, 60]),
            new SettingDefinition('groups.gift-advice', 'Who approved giving to groups', 'The lawyer and the date. Without it nothing is promised or given.', 'text', null, ['max:160'], isSensitive: true),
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
        return [GroupAccounts::class => Accounts::class, HomeGifts::class => Gifts::class];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'listing.changed' => [OnHomeMoved::class], 'billing.paid' => [OnPackagePaid::class]];
    }

    public function commands(): array
    {
        return [GiveGifts::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('groups:gifts')->dailyAt('03:40')->withoutOverlapping(60)->onOneServer();
    }

    public function finds(): string
    {
        return GroupsFinds::class;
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

    public function samples(): string
    {
        return GroupsSamples::class;
    }

    public function moments(): string
    {
        return SupporterMoments::class;
    }
}
