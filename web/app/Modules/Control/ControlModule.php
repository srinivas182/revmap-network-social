<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;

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
            new MenuItem('Modules and switches', '/admin/modules', 'switches', 30, StaffArea::Switches),
            new MenuItem('Activity', '/admin/activity', 'activity', 60, StaffArea::Activity),
        ];
    }
}
