<?php

declare(strict_types=1);

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Console\Scheduling\Schedule as Clock;
use Illuminate\Support\Facades\Schedule;

Schedule::command('platform:heartbeat')->everyMinute()->withoutOverlapping(5);
Schedule::command('platform:check-health')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('platform:backup --when-due')->everyMinute()->runInBackground()->withoutOverlapping(240)->onOneServer();
Schedule::command('platform:copy-files')->everyTenMinutes()->runInBackground()->withoutOverlapping(240)->onOneServer();
Schedule::command('platform:copy-files --full')->timezone('Australia/Melbourne')->dailyAt('03:15')->runInBackground()->withoutOverlapping(720)->onOneServer();
Schedule::command('platform:verify-backup')->timezone('Australia/Melbourne')->weeklyOn(0, '04:00')->withoutOverlapping(240)->onOneServer();
Schedule::command('queue:prune-failed --hours=720')->daily()->onOneServer();

foreach (app(ModuleRegistry::class)->all() as $module) {
    $module->schedule(app(Clock::class));
}
