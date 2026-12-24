<?php

declare(strict_types=1);

namespace App\Modules\Overview;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;

final class OverviewModule extends Module
{
    public function key(): string
    {
        return 'overview';
    }

    public function name(): string
    {
        return 'Admin dashboard';
    }

    public function description(): string
    {
        return 'Shows what needs you now, with numbers from every module.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menu(): array
    {
        return [new MenuItem('Dashboard', '/admin', 'home', 10)];
    }
}
