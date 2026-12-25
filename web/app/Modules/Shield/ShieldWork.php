<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final class ShieldWork implements ProvidesWork
{
    public function waiting(): array
    {
        return array_values(Alarm::query()->where('state', '!=', 'closed')->where('is_drill', false)->orderBy('id')->limit(50)->get()->map(fn (Alarm $one): WorkItem => new WorkItem("security.{$one->id}", StaffArea::Security, 'Security', $one->title, $one->words, '/admin/security', $one->first_at, $one->level === 'high' ? 1 : 24))->all());
    }
}
