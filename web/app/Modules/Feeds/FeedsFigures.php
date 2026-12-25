<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Reports\Check;
use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FeedsFigures implements ProvidesFigures
{
    public function figures(array $months): array
    {
        $items = fn (): Builder => DB::table('feed_items');
        [$all, $failed] = [Months::of($items(), 'created_at', $months), Months::of($items()->where('status', 'failed'), 'created_at', $months)];

        return [
            new Figure('CRM links', 'Updates of homes', $all, 'CRM feeds', href: '/admin/feeds', isTotal: true),
            new Figure('CRM links', 'Updates that failed', $failed, 'CRM feeds', href: '/admin/feeds'),
            new Figure('CRM links', 'Usual time until an update is live, in seconds', Months::of($items()->whereNotNull('done_at'), 'created_at', $months, 'percentile_cont(0.5) within group (order by extract(epoch from done_at - created_at))'), 'CRM feeds', 'count', 'middle', '/admin/feeds'),
        ];
    }

    public function checks(): array
    {
        $stopped = DB::table('feed_connections')->whereNotNull('alert')->count();

        return [new Check('CRM links', $stopped === 0, $stopped === 0 ? 'Every link sends as it should.' : $stopped.($stopped === 1 ? ' link needs a look.' : ' links need a look.'), '/admin/feeds')];
    }
}
