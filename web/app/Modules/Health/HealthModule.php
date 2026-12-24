<?php

declare(strict_types=1);

namespace App\Modules\Health;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;

final class HealthModule extends Module
{
    public function key(): string
    {
        return 'health';
    }

    public function name(): string
    {
        return 'Platform health';
    }

    public function description(): string
    {
        return 'Watches speed, errors and every part of the platform, and warns the team.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Platform health', '/admin/health', 'health', 40, StaffArea::Health)];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('health.alert-email', 'Send warnings to', 'Leave empty to send none.', 'email', null),
            new SettingDefinition('health.slow-ms', 'A page is slow above (milliseconds)', 'Pages slower than this are counted as slow.', 'integer', 1000, ['min:100', 'max:10000']),
        ];
    }

    public function commands(): array
    {
        return [Heartbeat::class, CheckHealth::class];
    }

    public function overview(): string
    {
        return HealthOverview::class;
    }
}
