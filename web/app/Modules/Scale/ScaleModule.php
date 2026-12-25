<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;

final class ScaleModule extends Module
{
    public function key(): string
    {
        return 'scale';
    }

    public function name(): string
    {
        return 'Speed and drills';
    }

    public function description(): string
    {
        return 'Load tests and recovery drills, with the time each one took.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Speed and drills', '/admin/trials', 'speed', 42, StaffArea::Health)];
    }

    public function settings(): array
    {
        return [new SettingDefinition('scale.launch-people', 'People at once before the launch', 'The load test must pass with this many. 25,000 is the goal for all of Australia; one region needs far fewer.', 'integer', 1000, ['min:50', 'max:100000'], normal: [400, 25000])];
    }

    public function commands(): array
    {
        return [MakeLoad::class, LoadTest::class, SaveTrial::class];
    }

    public function launch(): string
    {
        return ScaleGates::class;
    }
}
