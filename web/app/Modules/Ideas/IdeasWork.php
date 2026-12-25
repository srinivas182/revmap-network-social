<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Illuminate\Support\Str;

final class IdeasWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('ideas.hours');

        // A security report shows no words here: more people see this list than may read it.
        return array_values(Idea::query()->where('step', 'new')->whereNull('first_id')->orderByRaw("kind = 'security' desc")->orderBy('id')->limit(200)->get()->map(fn (Idea $one): WorkItem => $one->isPrivate()
            ? new WorkItem("idea.{$one->id}", StaffArea::Health, 'Security report', 'Someone reported a security problem', 'Private. Look now.', "/admin/ideas/{$one->id}", $one->created_at, 4, $one->user_id)
            : new WorkItem("idea.{$one->id}", StaffArea::Ideas, $one->kind === 'idea' ? 'Idea' : 'Something is wrong', $one->title, Str::limit($one->words, 90), "/admin/ideas/{$one->id}", $one->created_at, $hours, $one->user_id))->all());
    }
}
