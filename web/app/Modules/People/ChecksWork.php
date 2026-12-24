<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final class ChecksWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        return array_values(Check::query()->with(['membership.user', 'membership.agency'])->where('status', 'waiting')->orderBy('id')->limit(500)->get()->map(fn (Check $one): WorkItem => new WorkItem(
            "check.{$one->id}", StaffArea::Approvals, $one->membership->status === 'active' ? 'New licence' : 'New member', $one->business_name ?? $one->membership->agency->name ?? $one->membership->user->name,
            "{$one->membership->user->name}, {$one->membership->role->label()}", "/admin/approvals/{$one->id}", $one->created_at, (int) $this->settings->get('people.check-hours'), $one->membership->user_id,
        ))->all());
    }
}
