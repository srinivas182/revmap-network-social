<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class Tidy extends Command
{
    protected $signature = 'watchover:tidy';

    protected $description = 'Delete old notes about faults';

    public function handle(Settings $settings): int
    {
        $before = now()->subDays((int) $settings->get('watchover.keep-days'));
        DB::table('fault_hours')->where('hour', '<', $before)->delete();
        // One that is on the list stays, so we know it when it comes back.
        DB::table('faults')->where('last_at', '<', $before)->whereNull('idea_id')->delete();

        return self::SUCCESS;
    }
}
