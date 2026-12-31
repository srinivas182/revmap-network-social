<?php

declare(strict_types=1);

namespace App\Platform\Events;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * News about money that no module could work on, because of a fault that is repaired by now. Each listener reads what is
 * true today and works once, so coming late does no harm. Other news is not sent again: a newer one is there already.
 */
final class TryAgain extends Command
{
    protected $signature = 'events:try-again {--days=3}';

    protected $description = 'Sends failed news about money once more';

    public function handle(): int
    {
        $some = DB::table('event_deliveries')->join('event_log', 'event_log.id', '=', 'event_id')
            ->where('event_deliveries.status', 'failed')->where('event_log.name', 'like', 'billing.%')
            ->where('event_log.created_at', '>=', now()->subDays((int) $this->option('days')))->where('finished_at', '<=', now()->subMinutes(30))
            ->orderBy('event_deliveries.id')->limit(500)->get(['event_deliveries.id', 'event_id', 'module', 'listener']);

        foreach ($some as $one) {
            // Only whoever turns it back sends it, so two servers never send it twice.
            DB::table('event_deliveries')->where(['id' => $one->id, 'status' => 'failed'])->update(['status' => 'waiting', 'finished_at' => null]) === 1
                && DeliverEvent::dispatch((string) $one->event_id, (string) $one->module, (string) $one->listener);
        }

        $this->info("{$some->count()} sent again.");

        return self::SUCCESS;
    }
}
