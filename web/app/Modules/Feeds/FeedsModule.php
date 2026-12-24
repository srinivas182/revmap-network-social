<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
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

    public function commands(): array
    {
        return [CollectFiles::class, CleanUp::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('feeds:collect')->everyMinute()->withoutOverlapping(10)->onOneServer();
        $schedule->command('feeds:clean-up')->daily()->onOneServer();
    }

    public function overview(): string
    {
        return FeedsOverview::class;
    }
}
