<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class FeedsModule extends Module
{
    public function key(): string
    {
        return 'feeds';
    }

    public function name(): string
    {
        return 'CRM feeds';
    }

    public function description(): string
    {
        return 'Takes listings from Eagle and any CRM that sends ReaXML, and keeps them fresh.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('CRM feeds', '/admin/feeds', 'feeds', 18, StaffArea::Feeds)];
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => $this->menu(),
            $role->agencyId !== null && $role->can(Permission::Crm) && app(Features::class)->enabled('feeds.self-service', auth()->user()) => [new MenuItem('Your CRM', '/crm', 'feeds', 17, permission: Permission::Crm)],
            default => [],
        };
    }

    public function features(): array
    {
        return [
            new Feature('feeds.self-service', 'Agencies connect their CRM', 'The page where an agency connects its CRM and answers questions.'),
            ...array_map(fn (Crm $crm): Feature => new Feature($crm->switch(), "{$crm->label()} is open", $crm === Crm::Other ? 'Any CRM that sends ReaXML by a private link.' : 'Turn on when this company has added Social Real Estate.'), Crm::cases()),
        ];
    }

    public function settings(): array
    {
        return [new SettingDefinition('feeds.alert-email', 'Send feed warnings to', 'We email this address when an agency\'s feed stops, and when it works again.', 'email', null)];
    }

    public function commands(): array
    {
        return [CollectFiles::class, CleanUp::class, Watch::class, Nightly::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('feeds:collect')->everyMinute()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:watch')->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:nightly')->dailyAt('02:20')->timezone('Australia/Melbourne')->onOneServer();
        $schedule->command('feeds:clean-up')->daily()->onOneServer();
    }

    public function overview(): string
    {
        return FeedsOverview::class;
    }
}
