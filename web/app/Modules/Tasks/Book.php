<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Tasks\Contracts\NewTask;
use App\Modules\Tasks\Contracts\TaskBook;
use App\Platform\Features\Features;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Makes, changes and ends tasks, and tells the people it matters to. */
final readonly class Book implements TaskBook
{
    public function __construct(private Notifier $notifier, private Features $features, private People $people) {}

    public function give(NewTask $task): ?int
    {
        $for = User::query()->whereKey($task->for)->whereNull('suspended_at')->first();

        if ($for === null || ! $this->features->enabled('module.tasks', $for)) {
            return null;
        }

        $known = $task->key === null ? null : Job::query()->where('key', $task->key)->first();

        if ($known !== null) {
            return $known->id;
        }

        $job = $this->add($for, $task->by === null ? null : User::query()->whereKey($task->by)->first(), ['kind' => $task->kind, 'agency_id' => $task->agencyId, 'title' => Str::limit($task->title, 155), 'details' => $task->details, 'about' => $task->about === null ? null : Str::limit($task->about, 195), 'link' => $task->link, 'due_on' => $task->dueOn, 'is_urgent' => $task->isUrgent, 'steps' => array_map(fn (string $text): array => ['text' => $text, 'done' => false], $task->steps), 'key' => $task->key]);

        return $job->id;
    }

    /** @param array<string, mixed> $with */
    public function add(User $for, ?User $by, array $with): Job
    {
        $job = Job::query()->create([...$with, 'for_user_id' => $for->id, 'by_user_id' => $by?->id]);
        $by?->id === $for->id || $this->toldGiven($job, $for, $by);

        return $job;
    }

    /**
     * Tasks that this person may open: their own, those they gave, and those of the team they run.
     *
     * @return Builder<Job>
     */
    public function open(User $user): Builder
    {
        $agency = $this->people->runs();
        $isStaff = $this->people->isStaff($user);

        return Job::query()->where(fn (Builder $any) => $any->where('for_user_id', $user->id)->orWhere('by_user_id', $user->id)
            ->when($agency !== null, fn (Builder $some) => $some->orWhere(fn (Builder $team) => $team->where('agency_id', $agency)->where('kind', 'team')))
            ->when($isStaff, fn (Builder $some) => $some->orWhere('kind', 'staff')));
    }

    /** Only who gave it, or who runs the team, changes what the task is. */
    public function mayChange(User $user, Job $job): bool
    {
        return $job->by_user_id === $user->id || ($job->by_user_id === null && $job->for_user_id === $user->id) || ($job->kind === 'team' && $job->agency_id !== null && $job->agency_id === $this->people->runs()) || ($job->kind === 'staff' && $this->people->isStaff($user));
    }

    public function done(Job $job, User $by, bool $isDone): void
    {
        $changed = DB::transaction(function () use ($job, $by, $isDone): bool {
            $job->setRawAttributes(Job::query()->whereKey($job->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);

            // Two presses make it done once, so a task that repeats comes back once.
            if (($job->done_at !== null) === $isDone) {
                return false;
            }

            $job->update(['done_at' => $isDone ? now() : null, 'done_by' => $isDone ? $by->id : null, 'asked_at' => null]);

            if ($isDone && $job->repeats !== null) {
                $from = $job->due_on === null || $job->due_on->lt(Job::today()) ? Job::today() : $job->due_on;
                $next = ['day' => $from->addDay(), 'week' => $from->addWeek(), 'month' => $from->addMonthNoOverflow()][$job->repeats] ?? $from->addWeek();
                Job::query()->create([...$job->only(['for_user_id', 'by_user_id', 'agency_id', 'kind', 'title', 'details', 'about', 'link', 'due_at', 'is_urgent', 'repeats']), 'due_on' => $next->toDateString(), 'steps' => array_map(fn (array $step): array => [...$step, 'done' => false], $job->steps)]);
            }

            return true;
        });

        if ($changed && $isDone && $job->isGiven() && $by->id !== $job->by_user_id && $job->giver !== null) {
            $this->tell($job->giver, $job, 'done', "{$by->firstName()} finished: {$job->title}", $job->about);
        }
    }

    public function note(Job $job, User $by, string $words, bool $isQuestion): void
    {
        $job->notes()->create(['user_id' => $by->id, 'words' => $words, 'created_at' => now()]);
        $isAnswer = $job->asked_at !== null && $by->id !== $job->for_user_id;
        $job->update(['asked_at' => $isQuestion && $by->id === $job->for_user_id && $job->isGiven() ? now() : ($isAnswer ? null : $job->asked_at)]);
        $other = $by->id === $job->for_user_id ? $job->giver : $job->person;

        if ($other !== null && $other->id !== $by->id) {
            // The words stay on the site, where only they can read them.
            $this->tell($other, $job, 'note', $isQuestion ? "{$by->firstName()} has a question about a task" : "{$by->firstName()} wrote about a task", $job->title);
        }
    }

    public function handOver(Job $job, User $to, User $by): void
    {
        $job->update(['for_user_id' => $to->id, 'asked_at' => null]);
        $this->toldGiven($job->unsetRelation('person'), $to, $by);
    }

    private function toldGiven(Job $job, User $for, ?User $by): void
    {
        $who = $by === null ? 'You have a new task' : "{$by->firstName()} gave you a task";
        $day = $job->due_on === null ? null : 'Please do it by '.$job->due_on->format('l j F').($job->due_at === null ? '' : ', '.date('g:i a', (int) strtotime($job->due_at))).'.';
        $this->notifier->tell($for, new Alert(AlertKind::Task, "task.{$job->id}.given.{$for->id}", "{$who}: {$job->title}", $job->about, "/tasks?open={$job->id}", new Letter("{$who}: {$job->title}", $job->title, $for->firstName(), array_values(array_filter([$by === null ? null : "{$by->name} asks you to do this.", $job->about, $day])), button: 'Open the task', link: url("/tasks?open={$job->id}"), note: 'You can mark it done or ask a question there.', key: 'tasks.given')));
    }

    private function tell(User $to, Job $job, string $what, string $title, ?string $words): void
    {
        $this->notifier->tell($to, new Alert(AlertKind::Task, "task.{$job->id}.{$what}.".now()->timestamp, $title, $words, "/tasks?open={$job->id}", wait: 5));
    }
}
