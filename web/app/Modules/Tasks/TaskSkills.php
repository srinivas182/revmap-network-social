<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\Plan;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use App\Platform\Support\PlainTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** "What tasks are due today?" and "Remind me to call Mia tomorrow at 3pm". */
final readonly class TaskSkills implements ProvidesSkills
{
    public function __construct(private Book $book, private People $people) {}

    public function skills(Asker $asker): array
    {
        return $asker->user === null ? [] : [
            new Skill('tasks.look', 'Show their tasks. "What is due today?"', ['when' => 'late, today, tomorrow, week, done or all', 'words' => 'a word in the task, if they said one'], false),
            new Skill('tasks.add', 'Make a task or a reminder. "Remind me to call Mia tomorrow at 3pm"', ['words' => 'what must be done with the day and time exactly as they said it, such as: call Mia tomorrow 3pm', 'for' => 'the name of the colleague who must do it; empty for themselves']),
            new Skill('tasks.done', 'Mark a task as done. "The photos task is done"', ['words' => 'words from the title of the task']),
            new Skill('tasks.move', 'Move a task to another day. "Move the photos task to Friday"', ['words' => 'words from the title of the task', 'when' => 'the new day as they said it']),
        ];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        $text = trim((string) preg_replace(['/^(?:(?:please|can you|could you|hey|ok)[ ,]+)+/i', '/\b((?:task|reminder|to-?do)) for me\b/i'], ['', '$1'], trim($words)), " \t?!.");

        return match (true) {
            preg_match('/^remind me (?:to |about |of )?(.{2,})$/iu', $text, $part) === 1 => new Wish('tasks.add', ['words' => (string) preg_replace('/^((?:on |at |in |next |this )?(?:[\w:]+ ){1,4})to (?=\p{L})(.+)$/iu', '$2 $1', $part[1])]),
            preg_match('/^(?:create|add|make|set up|set|new)(?: me)?(?: an?| the)?(?: new)? (?:task|to-?do|reminder)(?: for (?!me\b|today|tomorrow|next|mon|tue|wed|thu|fri|sat|sun)(\p{L}+(?: \p{L}+)?))?(?:,? (?:to|that|for|about|saying|called)\b|\s*[:,-])\s*(.{2,})$/iu', $text, $part) === 1 => new Wish('tasks.add', ['words' => $part[2], 'for' => $part[1]]),
            preg_match('/^(?:(?:add|new|create)(?: an?)?(?: new)? (?:task|to-?do)|task\s*:)\s*[:,-]?\s+(?!(?:to|that|for|about|saying|called)\b)(.{2,})$/iu', $text, $part) === 1 && ! str_ends_with(trim($words), '?') => new Wish('tasks.add', ['words' => $part[1]]),
            preg_match('/^(?:create|add|make|set up|set|new|give me)(?: me)?(?: an?| the)?(?: new)? (?:task|to-?do|reminder)$/iu', $text) === 1 => new Wish('tasks.add'),
            preg_match('/^(?:move|put|shift|change)(?: the)? (.{2,}?) (?:task|to-?do) to (.{2,})$/iu', $text, $part) === 1 => new Wish('tasks.move', ['words' => $part[1], 'when' => $part[2]]),
            preg_match('/^(?:mark|tick off|tick|close|complete|finish)(?: the)?(?: task)? (.{2,}?)(?: task)?(?: as)? ?(?:done|complete|completed|finished)?$/iu', $text, $part) === 1 && preg_match('/\b(task|to-?do|done)\b/i', $text) === 1 => new Wish('tasks.done', ['words' => $part[1]]),
            preg_match('/\b(tasks?|to-?dos?|reminders|is due|am i late|overdue)\b/i', $text) === 1 && preg_match('/\b(what|which|show|list|any|how many|due|overdue|late|have i|do i have|my)\b/i', $text) === 1 && preg_match('/\b(create|add|make|set|move|mark|give|how (do|can) i|workflow)\b/i', $text) === 0 => new Wish('tasks.look', ['when' => match (true) {
                preg_match('/\b(late|overdue)\b/i', $text) === 1 => 'late', preg_match('/\btoday\b/i', $text) === 1 => 'today', preg_match('/\btomorrow\b/i', $text) === 1 => 'tomorrow', preg_match('/\bweek\b/i', $text) === 1 => 'week', preg_match('/\b(done|finished|completed)\b/i', $text) === 1 => 'done', default => 'all',
            }]),
            default => null,
        };
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $user = $this->user($asker);
        $when = $said['when'] ?? 'all';
        $day = Job::today();
        $mine = Job::query()->where('for_user_id', $user->id)->when(($said['words'] ?? '') !== '', fn (Builder $query) => $query->whereLike('title', '%'.addcslashes($said['words'], '%_\\').'%'));

        if ($when === 'done') {
            $done = (clone $mine)->where('done_at', '>', now()->subDays(7))->orderByDesc('done_at')->limit(8)->get();

            return new Found($done->isEmpty() ? 'You finished no task in the last 7 days.' : 'You finished '.self::count($done->count()).' in the last 7 days.', 90, items: $this->items($done), steps: self::all());
        }

        $open = Job::inOrder((clone $mine)->whereNull('done_at'))->when($when !== 'all', fn (Builder $query) => match ($when) {
            'late' => $query->where('due_on', '<', $day->toDateString()), 'tomorrow' => $query->where('due_on', $day->addDay()->toDateString()), 'week' => $query->where('due_on', '<=', $day->endOfWeek()->toDateString()),
            // Whoever asks about today also needs to hear what is late.
            default => $query->where('due_on', '<=', $day->toDateString()),
        });
        $total = (clone $open)->count();
        $jobs = $open->limit(8)->get();
        $late = $jobs->filter(fn (Job $one): bool => $one->when() === 'late')->count();
        $name = ['late' => 'late', 'today' => 'for today', 'tomorrow' => 'for tomorrow', 'week' => 'for this week'][$when] ?? 'open';

        return new Found($total === 0 ? ($when === 'late' ? 'Nothing is late. Well done.' : "You have no tasks {$name}.") : 'You have '.self::count($total)." {$name}.".($late > 0 && $when !== 'late' ? ($total === 1 ? ' It is late.' : " {$late} of them ".($late === 1 ? 'is' : 'are').' late.') : ''), 90, items: $this->items($jobs), steps: self::all());
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        $user = $this->user($asker);
        $words = trim($said['words'] ?? '');

        if ($skill === 'tasks.add') {
            $read = PlainTime::read($words, Job::today());
            mb_strlen($read['title']) >= 2 || throw new NotClear('What must be done? Say it like: call Mia tomorrow at 3pm.', 'words');
            $plans = [];

            foreach ($this->whom($user, trim($said['for'] ?? '')) as $id => $name) {
                $plans[] = new Plan($id === $user->id ? 'New task' : "New task for {$name}", array_filter(['Task' => mb_substr($read['title'], 0, 160), 'When' => self::when($read['due_on'], $read['due_at']), 'Repeats' => $read['repeats'] === null ? '' : Job::REPEATS[$read['repeats']], 'Mark' => $read['is_urgent'] ? 'Urgent' : '']), [...$read, 'title' => mb_substr($read['title'], 0, 160), 'for' => $id], 'Add it');
            }

            return $plans;
        }

        $jobs = $this->find($user, $words);
        $day = null;

        if ($skill === 'tasks.move') {
            $day = PlainTime::read('x '.($said['when'] ?? ''), Job::today())['due_on'] ?? throw new NotClear('To which day? Say it like: Friday, or 3 March.', 'when');
        }

        return array_values($jobs->map(fn (Job $one): Plan => $day === null ? new Plan('Mark as done', ['Task' => $one->title], ['id' => $one->id], 'Done') : new Plan('Move a task', ['Task' => $one->title, 'To' => CarbonImmutable::parse($day)->format('l j F')], ['id' => $one->id, 'day' => $day], 'Move it'))->all());
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        $user = $this->user($asker);

        if ($skill === 'tasks.add') {
            $link = $this->people->link($user, (int) $exact['for']) ?? throw new NotClear('You cannot give this person a task any more.');
            $for = User::query()->findOrFail((int) $exact['for']);
            $job = $this->book->add($for, $user, ['kind' => $link['kind'], 'agency_id' => $link['agency'], ...array_intersect_key($exact, array_flip(['title', 'due_on', 'due_at', 'is_urgent', 'repeats']))]);

            return new Done($for->id === $user->id ? 'Added to your tasks.' : "{$for->firstName()} has it now.", 'Open the task', "/tasks?open={$job->id}".($for->id === $user->id ? '' : '&who=given'));
        }

        $job = $this->book->open($user)->whereNull('done_at')->find((int) $exact['id']) ?? throw new NotClear('This task is done or gone.');

        if ($skill === 'tasks.done') {
            $this->book->done($job, $user, true);

            return new Done('Done. Well done.', 'Open my tasks', '/tasks');
        }

        $job->update(['due_on' => $exact['day']]);

        return new Done('Moved to '.CarbonImmutable::parse($exact['day'])->format('l j F').'.', 'Open the task', "/tasks?open={$job->id}");
    }

    private function user(Asker $asker): User
    {
        return $asker->user ?? throw new NotClear('Please sign in first.');
    }

    /** @return Collection<int, Job> */
    private function find(User $user, string $words): Collection
    {
        $words = trim((string) preg_replace('/\b(the|my|task|to-?do)\b/i', '', $words));
        mb_strlen($words) >= 2 || throw new NotClear('Which task? Use some words from it.', 'words');
        $query = $this->book->open($user)->whereNull('done_at');

        foreach (preg_split('/\s+/', $words) ?: [] as $word) {
            $query->whereLike('title', '%'.addcslashes($word, '%_\\').'%');
        }

        $jobs = Job::inOrder($query)->limit(5)->get();

        return $jobs->isEmpty() ? throw new NotClear("I found no open task with \"{$words}\".") : $jobs;
    }

    /** @return array<int, string> the people who fit the name */
    private function whom(User $user, string $name): array
    {
        if ($name === '' || in_array(Str::lower($name), ['me', 'myself'], true)) {
            return [$user->id => 'you'];
        }

        $all = $this->people->of($user);
        $names = $all['team'] + $all['staff'] + array_map(fn (array $one): string => $one['name'], $all['clients']);
        $fit = array_filter($names, fn (string $one): bool => Str::contains(Str::lower($one), Str::lower($name)));

        return $fit === [] ? throw new NotClear("I found nobody called {$name} whom you may give a task.") : array_slice($fit, 0, 5, true);
    }

    /**
     * @param  Collection<int, Job>  $jobs
     * @return list<array{title: string, detail: string, action: string, href: string}>
     */
    private function items(Collection $jobs): array
    {
        return array_values($jobs->map(fn (Job $one): array => ['title' => $one->title, 'detail' => $one->done_at !== null ? 'Done' : ($one->when() === 'late' ? 'Late since '.$one->due_on?->format('j F') : (self::when($one->due_on?->toDateString(), $one->due_at) ?: 'No day')), 'action' => 'Open', 'href' => "/tasks?open={$one->id}"])->all());
    }

    private static function when(?string $day, ?string $time): string
    {
        if ($day === null) {
            return '';
        }

        $date = CarbonImmutable::parse($day);

        return ($date->eq(Job::today()) ? 'Today' : ($date->eq(Job::today()->addDay()) ? 'Tomorrow, '.$date->format('j F') : $date->format('l j F'))).($time === null ? '' : ', '.date('g:i a', (int) strtotime($time)));
    }

    private static function count(int $total): string
    {
        return $total === 1 ? '1 task' : "{$total} tasks";
    }

    /** @return list<array{kind: string, label: string, href: string}> */
    private static function all(): array
    {
        return [['kind' => 'link', 'label' => 'Open my tasks', 'href' => '/tasks']];
    }
}
