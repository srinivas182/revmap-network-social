<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Modules\Rentals\Contracts\Renting;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class RentalsModule extends Module
{
    public function key(): string
    {
        return 'rentals';
    }

    public function name(): string
    {
        return 'Applying for a rental';
    }

    public function description(): string
    {
        return 'A person fills in one form and uses it for every home. The agent reads, asks references and answers, and what nobody needs is deleted.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('rentals.advice', 'Who approved the form and the steps for rentals', 'The lawyer and the date. Nobody can apply without it.', 'text', null, ['max:160'], isSensitive: true),
            new SettingDefinition('rentals.states', 'States where people can apply', 'With commas between them. Add VIC when the lawyer says that our form counts as the prescribed form there.', 'text', 'NSW, QLD, SA, WA, TAS, ACT, NT', ['regex:/^\s*(VIC|NSW|QLD|SA|WA|TAS|ACT|NT)(\s*,\s*(VIC|NSW|QLD|SA|WA|TAS|ACT|NT))*\s*$/']),
            new SettingDefinition('rentals.delete-days', 'Days until the form and papers are deleted after an answer', 'Victoria allows 30 days at most.', 'integer', 30, ['min:1', 'max:90'], normal: [7, 30]),
            new SettingDefinition('rentals.keep-months', 'Months the agent may keep them when the person says yes', 'For another home of the same agent. Victoria allows 6 months.', 'integer', 6, ['min:1', 'max:12'], normal: [3, 6]),
            new SettingDefinition('rentals.form-months', 'Months until an unused form is deleted', 'Counted from the last time someone used it.', 'integer', 12, ['min:1', 'max:36'], normal: [6, 12]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) => [new MenuItem('Applications', '/applications', 'applications', 16, permission: Permission::Listings)],
            $role->role === Role::Buyer => [new MenuItem('Renting', '/renting', 'applications', 16)],
            default => [],
        };
    }

    public function bindings(): array
    {
        return [Renting::class => Gate::class];
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnListingChanged::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [RentalsClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('rentals:clock')->dailyAt('02:40')->onOneServer();
    }

    public function help(): string
    {
        return RentalsHelp::class;
    }

    public function today(): string
    {
        return RentalsToday::class;
    }

    public function samples(): string
    {
        return RentalsSamples::class;
    }
}
