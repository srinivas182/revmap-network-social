<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final class ControlWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        return array_values(Change::query()->with('asker')->where('status', 'waiting')->where('created_at', '>', now()->subDays(7))->orderBy('id')->get()->map(fn (Change $one): WorkItem => new WorkItem("change.{$one->id}", $one->area, 'Second person', $one->title, "{$one->asker->name} asks: {$one->reason}", "/admin/changes/{$one->id}", $one->created_at, (int) $this->settings->get('control.change-hours'), $one->asked_by))->all());
    }
}
