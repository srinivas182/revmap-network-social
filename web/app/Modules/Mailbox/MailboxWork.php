<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class MailboxWork implements ProvidesWork
{
    public function waiting(): array
    {
        return array_values(DB::table('mail_reports')->whereNull('decided_at')->orderBy('id')->limit(200)->get()->map(fn (stdClass $one): WorkItem => new WorkItem("mail-report.{$one->id}", StaffArea::Support, 'Report', 'A reported SRE Mail', ReportsController::WHY[$one->why] ?? 'Reported', '/admin/mail-reports', CarbonImmutable::parse($one->created_at), 24, (int) $one->user_id))->all());
    }
}
