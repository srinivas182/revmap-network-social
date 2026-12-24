<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReleaseAlerts extends Command
{
    protected $signature = 'alerts:release';

    protected $description = 'Send the emails and texts that waited for the morning, or for someone who did not look';

    public function handle(Alerts $alerts): int
    {
        $alerts->release();
        DB::table('alerts')->where('created_at', '<', now()->subDays(90))->limit(10000)->delete();

        return self::SUCCESS;
    }
}
