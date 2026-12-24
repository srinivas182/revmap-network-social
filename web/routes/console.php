<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('platform:heartbeat')->everyMinute()->withoutOverlapping(5);
Schedule::command('platform:check-health')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('platform:backup')->timezone('Australia/Melbourne')->dailyAt('02:30')->withoutOverlapping(240)->onOneServer();
Schedule::command('platform:verify-backup')->timezone('Australia/Melbourne')->weeklyOn(0, '04:00')->withoutOverlapping(240)->onOneServer();
Schedule::command('queue:prune-failed --hours=720')->daily()->onOneServer();
