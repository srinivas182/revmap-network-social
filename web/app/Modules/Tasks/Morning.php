<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Features;
use Illuminate\Console\Command;

/** One email in the morning with what is late and what is for today. Nothing to do is no email. */
final class Morning extends Command
{
    protected $signature = 'tasks:morning';

    protected $description = 'Tell people what is late and what is due today, in one email';

    public function handle(Notifier $notifier, Features $features): int
    {
        $day = Job::today();
        // A task that is late for a month does not call every morning any more.
        $due = fn () => Job::query()->whereNull('done_at')->whereBetween('due_on', [$day->subDays(30)->toDateString(), $day->toDateString()]);

        User::query()->whereIn('id', $due()->select('for_user_id'))->whereNull('suspended_at')->lazyById(200)->each(function (User $user) use ($notifier, $features, $due, $day): void {
            if (! $features->enabled('module.tasks', $user)) {
                return;
            }

            $jobs = Job::inOrder($due()->where('for_user_id', $user->id))->limit(50)->get();
            $late = $jobs->filter(fn (Job $one): bool => $one->when() === 'late')->count();
            $today = $jobs->count() - $late;
            $title = implode(' and ', array_filter([$today === 0 ? null : "{$today} for today", $late === 0 ? null : "{$late} late"]));
            $notifier->tell($user, new Alert(AlertKind::Task, 'tasks.'.$day->toDateString(), "Your tasks: {$title}", $jobs->first()?->title, '/tasks', new Letter("Your tasks: {$title}", 'Good morning', $user->firstName(), ["You have {$title}."], button: 'Open my tasks', link: url('/tasks'), note: 'You can switch this email off under Alerts.', items: array_values($jobs->take(8)->map(fn (Job $one): array => ['title' => $one->title, 'text' => $one->when() === 'late' ? 'Late since '.$one->due_on?->format('j F') : ($one->due_at === null ? 'Today' : 'Today, '.date('g:i a', (int) strtotime($one->due_at))), 'link' => url("/tasks?open={$one->id}")])->all()), key: 'tasks.morning')));
        });

        return self::SUCCESS;
    }
}
