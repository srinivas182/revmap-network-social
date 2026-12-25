<?php

declare(strict_types=1);

namespace App\Modules\Helper;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Helper\Sign;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class HelperModule extends Module
{
    public function key(): string
    {
        return 'helper';
    }

    public function name(): string
    {
        return 'My helper';
    }

    public function description(): string
    {
        return 'One page for every role: what it noticed, with the proof, and what it can explain or write. It works without AI too.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('helper.away-days', 'Days that something stays away after "Not now"', 'Then it shows again, when it is still so.', 'integer', 7, ['min:1', 'max:90'], normal: [3, 30]),
            new SettingDefinition('helper.tell', 'Send alerts from the helper', 'Each Monday to the owner of an agency, and once to SRE for something unusual.', 'boolean', true),
        ];
    }

    public static function isFor(Role $role): bool
    {
        return $role !== Role::Buyer;
    }

    public function menuFor(RoleContext $role): array
    {
        return self::isFor($role->role) ? [new MenuItem('My helper', '/helper', 'helper', 11)] : [];
    }

    public function commands(): array
    {
        return [HelperClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('helper:clock')->dailyAt('08:05')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function boot(): void
    {
        // The dashboard shows the first two, without asking this module by name.
        Inertia::share('helperSigns', fn (): array => $this->first());
    }

    /** @return list<Sign> */
    private function first(): array
    {
        $user = auth()->user();
        $role = $user instanceof User && request()->is('dashboard', 'admin') ? app(CurrentRole::class)->get() : null;

        return ! $user instanceof User || $role === null || ! self::isFor($role->role) || ! app(Features::class)->enabled('module.helper', $user) ? [] : array_slice(app(Signs::class)->of($user, $role), 0, 2);
    }
}
