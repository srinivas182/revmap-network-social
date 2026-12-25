<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class InboxFigures implements ProvidesFigures
{
    public function figures(array $months): array
    {
        $help = fn (): Builder => DB::table('threads')->where('kind', 'support');

        return [
            new Figure('Help desk', 'People who asked for help', Months::of($help(), 'created_at', $months), 'Help desk', href: '/admin/support', isTotal: true),
            new Figure('Help desk', 'Usual first answer, in minutes', Months::of($help()->whereNotNull('first_answer'), 'created_at', $months, 'percentile_cont(0.5) within group (order by first_answer)'), 'Help desk', 'count', 'middle', '/admin/support'),
            new Figure('Help desk', 'Said it helped, of 100 who told us', Months::of($help()->whereNotNull('helped'), 'created_at', $months, 'avg(case when helped then 100 else 0 end)'), 'Help desk', 'count', 'middle', '/admin/support'),
        ];
    }

    public function checks(): array
    {
        return [];
    }
}
