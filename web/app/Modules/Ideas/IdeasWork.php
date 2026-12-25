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

        $back = Idea::query()->whereNotNull('back_at')->whereNull('first_id')->orderBy('back_at')->limit(50)->get()->map(fn (Idea $one): WorkItem => new WorkItem("idea-back.{$one->id}", $one->isPrivate() ? StaffArea::Health : StaffArea::Ideas, 'Came back', $one->isPrivate() ? 'A security fix did not hold' : $one->title, $one->isPrivate() ? 'Private. Look now.' : (string) $one->back_why, "/admin/ideas/{$one->id}", $one->back_at ?? $one->stepped_at, 24))->all();

        // A security report shows no words here: more people see this list than may read it.
        return [...array_values($back), ...array_values(Idea::query()->where('step', 'new')->whereNull('first_id')->orderByRaw("kind = 'security' desc")->orderBy('id')->limit(200)->get()->map(fn (Idea $one): WorkItem => $one->isPrivate()
            ? new WorkItem("idea.{$one->id}", StaffArea::Health, 'Security report', 'Someone reported a security problem', 'Private. Look now.', "/admin/ideas/{$one->id}", $one->created_at, 4, $one->user_id)
            : new WorkItem("idea.{$one->id}", StaffArea::Ideas, match ($one->kind) {
                'idea' => 'Idea', 'fault' => 'Fault', default => 'Something is wrong'
            }, $one->title, Str::limit($one->words, 90), "/admin/ideas/{$one->id}", $one->created_at, $hours, $one->user_id))->all())];
    }
}
