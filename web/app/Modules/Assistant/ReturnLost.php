<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReturnLost extends Command
{
    protected $signature = 'assistant:return-lost';

    protected $description = 'Give back credits for AI requests that never finished';

    public function handle(Credits $credits): int
    {
        DB::table('ai_uses')->where('status', 'running')->where('created_at', '<', now()->subMinutes(10))->limit(500)->pluck('id')->each(fn (int $id) => $credits->giveBack($id));

        return self::SUCCESS;
    }
}
