<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class InboxWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('support.report-hours');
        $reports = DB::table('thread_reports')->join('thread_messages as m', 'm.id', '=', 'message_id')->join('threads', 'threads.id', '=', 'm.thread_id')->whereNull('decided_at')->orderBy('thread_reports.id')->limit(200)->get(['thread_reports.id', 'thread_reports.why', 'thread_reports.created_at', 'threads.about']);

        return array_values($reports->map(fn (stdClass $one): WorkItem => new WorkItem("report.{$one->id}", StaffArea::Support, 'Reported message', ReportsController::WHY[$one->why] ?? 'Something else', $one->about, '/admin/support/reports', CarbonImmutable::parse($one->created_at), $hours))->all());
    }
}
