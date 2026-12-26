<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** States change duty on 1 July. Someone at SRE looks at each table after that day. */
final class ToolsWork implements ProvidesWork
{
    public function waiting(): array
    {
        return array_values(DB::table('duty_rates')->orderBy('id')->get()->filter(fn (object $one): bool => self::isLate((string) $one->checked_on))->map(fn (object $one): WorkItem => new WorkItem("duty.{$one->id}.".self::july()->year, StaffArea::Pages, 'Stamp duty', 'Check the table of '.Duty::NAMES[$one->state], 'States often change it on 1 July.', '/admin/duty', self::july(), 240))->all());
    }

    public static function isLate(string $checked): bool
    {
        return CarbonImmutable::parse($checked, 'Australia/Melbourne')->lt(self::july());
    }

    private static function july(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Australia/Melbourne');
        $july = $now->setDate($now->year, 7, 1)->startOfDay();

        return $july->isFuture() ? $july->subYear() : $july;
    }
}
