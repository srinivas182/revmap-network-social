<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Roles\RoleContext;

/** Notices when tasks pile up, or when one was moved past for too long. */
final readonly class TasksHelp implements ProvidesHelp
{
    public function __construct(private Features $features, private People $people, private Book $book) {}

    public function signs(User $user, RoleContext $role): array
    {
        if (! $this->features->enabled('module.tasks', $user)) {
            return [];
        }

        $day = Job::today();
        $late = Job::query()->where('for_user_id', $user->id)->whereNull('done_at')->where('due_on', '<', $day->toDateString());
        $count = (clone $late)->count();
        $oldest = Job::inOrder(clone $late)->first();
        $team = $this->people->runs() === null ? null : $this->book->open($user)->where('kind', 'team')->whereNull('done_at')->where('due_on', '<', $day->toDateString())->toBase()->selectRaw('for_user_id, count(*) as total')->groupBy('for_user_id')->orderByDesc('total')->first();

        return array_values(array_filter([
            $count >= 3 && $oldest?->due_on !== null ? new Sign('tasks.late', "{$count} of your tasks are late", 'Do one now, and move the others to a day that is real. A list you trust is shorter.', [['Late', (string) $count], ['The oldest', $oldest->title]], '/tasks', 'See my tasks', 'warn', 2) : null,
            $team !== null && (int) $team->total >= 3 ? new Sign('tasks.team', (User::query()->whereKey($team->for_user_id)->value('name') ?? 'Someone').' has late tasks', 'Ask what is in the way, or give some to a colleague.', [['Late tasks', (string) $team->total]], "/tasks?who=team&person={$team->for_user_id}", 'See them', 'warn', 3) : null,
        ]));
    }

    public function topics(User $user, RoleContext $role): array
    {
        return [];
    }
}
