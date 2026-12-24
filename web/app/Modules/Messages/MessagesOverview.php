<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use Illuminate\Support\Facades\DB;

final class MessagesOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $day = DB::table('message_log')->where('created_at', '>=', now()->subDay())
            ->selectRaw("count(*) as total, count(*) filter (where status = 'failed') as failed")->firstOrFail();
        $failed = (int) $day->failed;

        return [new Kpi('Messages in 24 hours', number_format((int) $day->total), $failed === 0 ? 'None failed' : "{$failed} failed", $failed === 0 ? 'good' : 'bad', order: 45)];
    }

    public function tasks(): array
    {
        return [];
    }
}
