<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Settings\Settings;
use App\Platform\Work\SecondPerson;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class ControlModule extends Module
{
    public function key(): string
    {
        return 'control';
    }

    public function name(): string
    {
        return 'Modules and switches';
    }

    public function description(): string
    {
        return 'Shows every module, who can see each feature, and what changed.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [
            new MenuItem('To decide', '/admin/work', 'approvals', 11),
            new MenuItem('Modules and switches', '/admin/modules', 'switches', 30, StaffArea::Switches),
            new MenuItem('Activity', '/admin/activity', 'activity', 60, StaffArea::Activity),
        ];
    }

    public function features(): array
    {
        return [new Feature('control.second-person', 'Two people for sensitive changes', 'Access to Admin, larger refunds, monthly credit and tax details need a yes from a second person at SRE. Works from two people on.'), new Feature('control.find', 'Search everything in HQ', 'A search at the top of every HQ page: pages, people, agencies, homes, stays, groups, invoices and the help desk.')];
    }

    public function settings(): array
    {
        return [new SettingDefinition('look.powered-by', 'Name in the line at the bottom', 'Every page after signing in ends with: Powered by, and this name.', 'string', 'Social Real Estate', ['max:60']), new SettingDefinition('control.change-hours', 'A second person answers within this many hours', 'After that, everyone who runs SRE hears it. After 7 days the question ends by itself.', 'integer', 24, ['min:1', 'max:96'])];
    }

    public function bindings(): array
    {
        return [SecondPerson::class => TwoPeople::class];
    }

    public function work(): string
    {
        return ControlWork::class;
    }

    public function samples(): string
    {
        return ControlSamples::class;
    }

    public function sensitive(): array
    {
        return ['control.setting' => ChangeSetting::class];
    }

    public function commands(): array
    {
        return [RemindWork::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('work:remind')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
    }

    public function boot(): void
    {
        Inertia::share('canFind', fn (): bool => app(CurrentRole::class)->get()?->role === Role::Admin && app(Features::class)->enabled('control.find', auth()->user()));
        // A band on every page says that someone looks at values that nobody else has.
        Inertia::share('poweredBy', fn (): string => (string) (app(Settings::class)->get('look.powered-by') ?: 'Social Real Estate'));
        Inertia::share('trial', fn (): array => array_map(fn (string $key): string => app(Settings::class)->definition($key)->label, array_keys(app(Settings::class)->trial())));
    }

    public function help(): string
    {
        return ControlHelp::class;
    }

    public function skills(): string
    {
        return DeskSkills::class;
    }
}
