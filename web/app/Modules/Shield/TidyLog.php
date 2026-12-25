<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class TidyLog extends Command
{
    protected $signature = 'shield:tidy';

    protected $description = 'Delete what the security log no longer needs';

    public function handle(Settings $settings): int
    {
        $before = now()->subDays((int) $settings->get('shield.keep-days'));
        DB::table('security_signs')->where('minute', '<', $before)->delete();
        DB::table('security_signs')->where('is_drill', true)->where('minute', '<', now()->subDay())->delete();
        DB::table('security_alerts')->where('state', 'closed')->where('closed_at', '<', now()->subYear())->delete();
        DB::table('closed_addresses')->where('until', '<', now())->delete();

        return self::SUCCESS;
    }
}
