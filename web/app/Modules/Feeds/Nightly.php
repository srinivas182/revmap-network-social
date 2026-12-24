<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Each night: learn how often each agency normally sends, then compare its homes with its CRM. */
final class Nightly extends Command
{
    protected $signature = 'feeds:nightly';

    protected $description = 'Learn the usual rhythm of each CRM link, and compare homes';

    public function handle(EagleAccount $eagle): int
    {
        $usual = DB::select("
            select connection_id, count(*) as gaps, ceil(extract(epoch from percentile_cont(0.95) within group (order by gap)) / 3600)::int as hours
            from (
                select connection_id, hour - lag(hour) over (partition by connection_id order by hour) as gap
                from (select distinct connection_id, date_trunc('hour', created_at) as hour from feed_items where connection_id is not null and created_at > now() - interval '60 days') as hours
            ) as waits where gap is not null group by connection_id");

        foreach ($usual as $one) {
            // Too few updates say nothing about what is usual.
            Connection::query()->whereKey($one->connection_id)->update(['usual_hours' => $one->gaps >= 5 ? min(9999, $one->hours) : null]);
        }

        // Spread over an hour, so one CRM is never asked for everything at once.
        foreach (Connection::query()->where('is_on', true)->whereNotNull('account')->get() as $index => $connection) {
            CompareHomes::possible($connection, $eagle) && CompareHomes::dispatch($connection->id)->delay(($index * 2) % 3600);
        }

        return self::SUCCESS;
    }
}
