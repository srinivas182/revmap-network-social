<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Modules\Launch\Contracts\OldPages;
use App\Platform\Features\Audience;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class LaunchModule extends Module
{
    public function key(): string
    {
        return 'launch';
    }

    public function name(): string
    {
        return 'Launch';
    }

    public function description(): string
    {
        return 'What must be right before we open, the first agencies, and what comes from the old website.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('launch.old-links', 'Old links work', 'Links of the old website lead to the right page here.'),
            new Feature('launch.pilot', 'Ask pilot agencies how the day was', 'A question on the dashboard from 3 pm, and a page for each pilot agency.', Audience::Pilot),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('launch.day', 'Opening day', 'Such as 2027-03-01. It only counts down; nothing opens by itself.', 'string', '', ['nullable', 'date_format:Y-m-d']),
            new SettingDefinition('launch.pilot-agencies', 'Pilot agencies that must say yes', 'Before the doors open.', 'integer', 1, ['min:1', 'max:20'], normal: [1, 5]),
            new SettingDefinition('launch.pilot-days', 'Days of the pilot', 'With real homes and real leads.', 'integer', 14, ['min:1', 'max:90'], normal: [7, 30]),
        ];
    }

    public function menu(): array
    {
        return [new MenuItem('Launch', '/admin/launch', 'launch', 5, StaffArea::Switches)];
    }

    public function bindings(): array
    {
        return [OldPages::class => OldLinks::class];
    }

    public function commands(): array
    {
        return [MoveCommand::class, MorningCheck::class, FreshStart::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('launch:morning')->weekdays()->timezone(Pilot::ZONE)->at('08:15')->onOneServer();
    }

    public function listeners(): array
    {
        return ['people.role-changed' => [OnRoleChanged::class]];
    }

    public function today(): string
    {
        return PilotToday::class;
    }

    public function samples(): string
    {
        return LaunchSamples::class;
    }

    public function launch(): string
    {
        return LaunchGates::class;
    }
}
