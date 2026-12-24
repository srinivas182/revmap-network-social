<?php

declare(strict_types=1);

namespace App\Modules\Control;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RemindWork extends Command
{
    protected $signature = 'work:remind';

    protected $description = 'Give each thing that waits an owner, and tell them when it is late';

    public function handle(WorkList $list): int
    {
        DB::table('sensitive_changes')->where('status', 'waiting')->where('created_at', '<', now()->subDays(7))->update(['status' => 'ended', 'updated_at' => now()]);
        $list->remind();
        DB::table('work_items')->where('done_at', '<', now()->subYear())->delete();

        return self::SUCCESS;
    }
}
