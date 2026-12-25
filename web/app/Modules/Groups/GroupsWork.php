<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final readonly class GroupsWork implements ProvidesWork
{
    public function __construct(private Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('groups.hours');

        return array_values(Group::query()->whereNotNull('sent_at')->orderBy('sent_at')->limit(200)->get()->map(fn (Group $one): WorkItem => new WorkItem("group.{$one->id}", StaffArea::People, 'Group page', $one->draft['name'] ?? $one->name, $one->isLive() ? 'They want to change their page.' : 'A new page, before the public sees it.', "/admin/groups/{$one->id}", $one->sent_at ?? $one->created_at, $hours, $one->sent_by))->all());
    }
}
