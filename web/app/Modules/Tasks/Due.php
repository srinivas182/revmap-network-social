<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Platform\Overview\Task;

/** What is late or due today, as lines for the first page and as the number in the menu. */
final class Due
{
    /** @return list<Task> */
    public static function of(User $user): array
    {
        $open = fn () => Job::query()->where('for_user_id', $user->id)->whereNull('done_at')->where('due_on', '<=', Job::today()->toDateString());
        $lines = [];

        foreach (Job::inOrder($open())->limit(4)->get() as $one) {
            $isLate = $one->when() === 'late';
            $lines[] = new Task($one->title, $isLate ? 'Late since '.$one->due_on?->format('j M') : ($one->due_at === null ? 'Today' : 'Today, '.date('g:i a', (int) strtotime($one->due_at))), 'Open', "/tasks?open={$one->id}", $isLate ? 'bad' : 'warn', $isLate || $one->is_urgent ? 2 : 3, 1);
        }

        $more = $open()->count() - count($lines);
        $asked = Job::query()->where('by_user_id', $user->id)->where('for_user_id', '<>', $user->id)->whereNull('done_at')->whereNotNull('asked_at')->count();
        $more > 0 && $lines[] = new Task("{$more} more tasks", 'Late or due today', 'See them', '/tasks', 'warn', 4, $more);
        $asked > 0 && $lines[] = new Task($asked === 1 ? 'Someone asks about a task' : "{$asked} questions about tasks", 'You gave it, so they wait for you', 'Answer', '/tasks?who=given', 'warn', 2, $asked);

        return $lines;
    }
}
