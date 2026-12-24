<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Personal details are not kept for ever. The numbers stay, the person goes. */
final class Forget extends Command
{
    protected $signature = 'leads:forget';

    protected $description = 'Remove names and contact details from old leads';

    public function handle(Settings $settings): int
    {
        Lead::query()->whereNull('cleared_at')->where('updated_at', '<', now()->subMonths((int) $settings->get('leads.keep-months')))->chunkById(500, function ($leads): void {
            DB::table('lead_events')->whereIn('lead_id', $leads->modelKeys())->update(['words' => null]);
            Lead::query()->whereKey($leads->modelKeys())->toBase()->update(['name' => 'Removed', 'email' => null, 'phone' => null, 'message' => null, 'person_id' => null, 'remind_at' => null, 'remind_of' => null, 'cleared_at' => now()]);
        });

        return self::SUCCESS;
    }
}
