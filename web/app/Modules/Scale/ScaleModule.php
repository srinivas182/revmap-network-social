<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;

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

    public function commands(): array
    {
        return [MakeLoad::class, LoadTest::class, SaveTrial::class];
    }
}
