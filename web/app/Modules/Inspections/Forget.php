<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Old visitors become numbers. */
final class Forget extends Command
{
    protected $signature = 'inspections:forget';

    protected $description = 'Remove the personal details of old visitors';

    public function handle(Settings $settings): int
    {
        Booking::query()->whereNull('cleared_at')->where('starts_at', '<', now()->subMonths((int) $settings->get('inspections.keep-months')))->update(['name' => 'Removed', 'email' => null, 'phone' => null, 'person_id' => null, 'reason' => null, 'feedback' => DB::raw("case when feedback is null then null else feedback || '{\"words\": null}'::jsonb end"), 'cleared_at' => now()]);

        return self::SUCCESS;
    }
}
