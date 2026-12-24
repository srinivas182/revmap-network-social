<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Facades\DB;

final class InboxOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $late = $this->late();

        return Thread::query()->where('kind', 'support')->doesntExist() ? [] : [new Kpi('People waiting for help', number_format($waiting = Thread::query()->where('kind', 'support')->whereNotNull('waits_since')->whereNull('closed_at')->count()), $late > 0 ? "{$late} late" : ($waiting === 0 ? 'Everyone has an answer' : 'All in time'), $late > 0 ? 'bad' : 'good', '/admin/support', order: 12)];
    }

    public function tasks(): array
    {
        $late = $this->late();
        $reports = DB::table('thread_reports')->whereNull('decided_at')->count();

        return array_values(array_filter([
            $late === 0 ? null : new Task($late === 1 ? '1 person waits too long for help' : "{$late} people wait too long for help", 'They should have had an answer by now.', 'Answer', '/admin/support', 'bad', 1),
            $reports === 0 ? null : new Task($reports === 1 ? '1 message was reported' : "{$reports} messages were reported", 'Read them and decide what happens.', 'Look', '/admin/support/reports', 'warn', 2),
        ]));
    }

    private function late(): int
    {
        return Thread::query()->where('kind', 'support')->whereNull('closed_at')->where('due_at', '<', now())->count();
    }
}
