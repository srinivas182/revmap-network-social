<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task as AiTask;
use App\Modules\People\Contracts\Faces;
use App\Platform\Overview\Task;
use App\Platform\Overview\Today;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Support\PlainTime;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** My tasks, the tasks I gave, and the tasks of my team. */
final class TasksController
{
    public function __construct(private readonly Book $book, private readonly People $people, private readonly CurrentRole $current, private readonly Faces $faces) {}

    public function index(#[CurrentUser] User $user, Request $request, Today $today, AiDesk $desk): Response
    {
        $role = $this->current->get();
        $hasTeam = $this->people->runs() !== null || $this->people->isStaff($user);
        $who = (string) $request->query('who');
        $who = in_array($who, $hasTeam ? ['mine', 'given', 'team'] : ['mine', 'given'], true) ? $who : 'mine';
        $person = $who === 'team' ? ($request->integer('person') ?: null) : null;
        $list = fn (): Builder => match ($who) {
            'mine' => Job::query()->where('for_user_id', $user->id),
            'given' => Job::query()->where('by_user_id', $user->id)->where('for_user_id', '<>', $user->id),
            default => $this->book->open($user)->whereIn('kind', ['team', 'staff'])->when($person !== null, fn (Builder $some) => $some->where('for_user_id', $person)),
        };
        $day = Job::today();
        $opened = $request->integer('open') ? $this->book->open($user)->find($request->integer('open')) : null;
        $jobs = Job::inOrder($list()->whereNull('done_at'))->with(['person', 'giver'])->withCount('notes')->limit(300)->get();
        $done = $list()->whereNotNull('done_at')->with(['person', 'giver'])->withCount('notes')->orderByDesc('done_at')->limit(30)->get();
        $days = $list()->toBase()->where('done_at', '>=', $day->subDays(13))->selectRaw("(done_at at time zone 'Australia/Melbourne')::date::text as day, count(*) as total")->groupBy('day')->pluck('total', 'day');

        return Inertia::render('tasks/index', [
            'who' => $who, 'hasTeam' => $hasTeam, 'mayGive' => $hasTeam || in_array($role?->role, [Role::Agent, Role::PropertyManager, Role::BuyersAgent], true), 'person' => $person, 'today' => $day->toDateString(),
            'jobs' => $jobs->map($this->row(...)), 'done' => $done->map($this->row(...)), 'opened' => $opened === null ? null : $this->whole($user, $opened),
            'counts' => [
                'late' => $list()->whereNull('done_at')->where('due_on', '<', $day->toDateString())->count(), 'today' => $list()->whereNull('done_at')->where('due_on', $day->toDateString())->count(),
                'open' => $list()->whereNull('done_at')->count(), 'week' => $list()->where('done_at', '>=', now('Australia/Melbourne')->startOfWeek()->utc())->count(),
                'asked' => Job::query()->where('by_user_id', $user->id)->whereNull('done_at')->whereNotNull('asked_at')->count(),
            ],
            'days' => array_map(fn (int $ago): array => ['at' => $at = $day->subDays($ago)->toDateString(), 'total' => (int) ($days[$at] ?? 0)], range(13, 0)),
            'team' => $who !== 'team' ? [] : $this->team($user, $day), 'lists' => $role === null ? [] : Lists::for($role->role), 'repeats' => Job::REPEATS,
            // The platform sees work too: a lead that waits, a home without photos. It stands on the same page.
            'also' => $who !== 'mine' || $role === null || $role->role === Role::Admin ? [] : array_slice(array_values(array_map(fn (Task $one): array => ['title' => $one->title, 'detail' => $one->detail, 'action' => $one->action, 'href' => $one->href, 'tone' => $one->tone], array_filter($today->of($user, $role)['tasks'], fn (Task $one): bool => ! str_starts_with($one->href, '/tasks')))), 0, 8),
            'ai' => $desk->offer($user, $role?->agencyId),
        ]);
    }

    /** Everyone this person may give a task to. Asked when the form opens. */
    public function people(#[CurrentUser] User $user): JsonResponse
    {
        $all = $this->people->of($user);

        return response()->json(['team' => array_map(fn (int $id): array => ['id' => $id, 'name' => $all['team'][$id]], array_keys($all['team'])), 'staff' => array_map(fn (int $id): array => ['id' => $id, 'name' => $all['staff'][$id]], array_keys($all['staff'])), 'clients' => array_map(fn (int $id): array => ['id' => $id, ...$all['clients'][$id]], array_keys($all['clients']))]);
    }

    /** One line is enough: "Call Mia tomorrow 3pm". */
    public function quick(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $words = $request->validate(['words' => ['required', 'string', 'max:300']], ['words.required' => 'Write what you want to do.'])['words'];
        $read = PlainTime::read($words, Job::today());

        if (mb_strlen($read['title']) < 2) {
            throw ValidationException::withMessages(['words' => 'Write what you want to do, not only when.']);
        }

        $read['title'] = mb_substr($read['title'], 0, 160);
        $this->book->add($user, $user, $read);

        return back()->with('message', 'Added'.($read['due_on'] === null ? '.' : ' for '.CarbonImmutable::parse($read['due_on'])->format('l j F').'.'));
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        [$for, $with] = $this->input($user, $request);
        $this->book->add($for, $user, $with);

        return back()->with('message', $for->id === $user->id ? 'Added to your tasks.' : "{$for->firstName()} has it now.");
    }

    public function show(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return response()->json($this->whole($user, $this->find($user, $id)));
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $job = $this->find($user, $id);
        abort_unless($this->book->mayChange($user, $job), 403, 'Only the person who gave this task can change it.');
        [$for, $with] = $this->input($user, $request, $job);
        $old = $job->for_user_id;
        // A step that was done stays done, also when another one is added.
        $done = array_column(array_filter($job->steps, fn (array $step): bool => $step['done']), 'text');
        $job->update([...$with, 'steps' => array_map(fn (array $step): array => ['text' => $step['text'], 'done' => in_array($step['text'], $done, true)], $with['steps'])]);
        $for->id === $old || $this->book->handOver($job, $for, $user);

        return back()->with('message', 'Saved.');
    }

    public function done(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $isDone = (bool) $request->validate(['done' => ['required', 'boolean']])['done'];
        $this->book->done($this->find($user, $id), $user, $isDone);

        return back()->with('message', $isDone ? 'Done. Well done.' : 'It is open again.');
    }

    public function step(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $job = $this->find($user, $id);
        $input = $request->validate(['step' => ['required', 'integer', 'min:0', 'max:29'], 'done' => ['required', 'boolean']]);
        $steps = $job->steps;
        abort_unless(isset($steps[(int) $input['step']]), 404);
        $steps[(int) $input['step']]['done'] = (bool) $input['done'];
        $job->update(['steps' => $steps]);

        return response()->json($this->whole($user, $job));
    }

    /** To another day, with one press. */
    public function move(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $day = $request->validate(['due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before:2100-01-01']])['due_on'] ?? null;
        $this->find($user, $id)->update(['due_on' => $day]);

        return back()->with('message', $day === null ? 'It has no day now.' : 'Moved to '.CarbonImmutable::parse($day)->format('l j F').'.');
    }

    public function note(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['words' => ['required', 'string', 'max:1000'], 'asks' => ['nullable', 'boolean']], ['words.required' => 'Write something first.']);
        $job = $this->find($user, $id);
        $this->book->note($job, $user, trim($input['words']), (bool) ($input['asks'] ?? false));

        return response()->json($this->whole($user, $job));
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $job = $this->find($user, $id);
        abort_unless($this->book->mayChange($user, $job), 403, 'Only the person who gave this task can remove it.');
        $job->delete();

        return redirect('/tasks')->with('message', 'Removed.');
    }

    /** AI writes the steps. The person changes them and saves. */
    public function steps(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $input = $request->validate(['title' => ['required', 'string', 'min:3', 'max:160'], 'details' => ['nullable', 'string', 'max:2000']]);
        $role = $this->current->get();
        $lines = fn (string $text): array => array_slice(array_values(array_filter(array_map(fn (string $line): string => mb_substr(trim((string) preg_replace('/^[\s\-*•\d.)]+/u', '', $line)), 0, 120), explode("\n", $text)))), 0, 8);
        $reply = $desk->ask($user, $role?->agencyId, AiTask::TaskSteps, 'You split one task into 3 to 7 short steps for a person in Australian real estate. One step on each line, no numbers, no headings, at most 9 words each, starting with a verb. Use only what the task says. No legal, tax or money advice: write "ask" and who to ask instead. Output only the steps.', 'Their role: '.($role?->label() ?? 'Member')."\nTask: {$input['title']}".(($input['details'] ?? '') === '' ? '' : "\nMore: {$input['details']}"), 60, fn (string $text): bool => count($lines($text)) >= 2);

        return response()->json(['steps' => $reply->text === null ? [] : $lines($reply->text), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    private function find(User $user, int $id): Job
    {
        return $this->book->open($user)->with(['person', 'giver'])->findOrFail($id);
    }

    /** @return array{User, array<string, mixed>} */
    private function input(User $user, Request $request, ?Job $job = null): array
    {
        $now = now('Australia/Melbourne');
        // A new task is for today or later. One that is late already may keep its day while someone changes its words.
        $earliest = 'after_or_equal:'.($job === null ? $now->toDateString() : '2020-01-01');
        $input = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:160'], 'details' => ['nullable', 'string', 'max:3000'], 'for' => ['nullable', 'integer'], 'due_on' => ['nullable', 'date_format:Y-m-d', $earliest, 'before:2100-01-01'], 'due_at' => ['nullable', 'date_format:H:i'],
            'is_urgent' => ['boolean'], 'repeats' => ['nullable', Rule::in(array_keys(Job::REPEATS))], 'steps' => ['array', 'max:30'], 'steps.*' => ['string', 'max:160'], 'about' => ['nullable', 'string', 'max:200'], 'link' => ['nullable', 'string', 'max:200', 'regex:#^/(leads|listings|property|messages|clients|inspections|offers)/[A-Za-z0-9/_-]+$#'],
        ], ['title.required' => 'Write what must be done.', 'title.min' => 'Write a little more.', 'due_on.after_or_equal' => 'This day is over. Choose today or later.']);

        if ($job === null && ($input['due_on'] ?? null) === $now->toDateString() && ($input['due_at'] ?? null) !== null && $input['due_at'] < $now->format('H:i')) {
            throw ValidationException::withMessages(['due_at' => "It is {$now->format('g:i a')} in Melbourne now. Choose a later time."]);
        }

        $to = (int) ($input['for'] ?? $user->id);
        // Who has it already may keep it, also when they are no longer on the list.
        $link = $job !== null && $job->for_user_id === $to ? ['kind' => $job->kind, 'agency' => $job->agency_id] : $this->people->link($user, $to);

        if ($link === null) {
            throw ValidationException::withMessages(['for' => 'You can give tasks to your team, and to your own sellers and buyers.']);
        }

        return [User::query()->findOrFail($to), ['kind' => $link['kind'], 'agency_id' => $link['agency'], 'title' => trim($input['title']), 'details' => $input['details'] ?? null, 'due_on' => $input['due_on'] ?? null, 'due_at' => $input['due_at'] ?? null, 'is_urgent' => (bool) ($input['is_urgent'] ?? false), 'repeats' => $input['repeats'] ?? null,
            'steps' => array_values(array_map(fn (string $text): array => ['text' => trim($text), 'done' => false], array_filter($input['steps'] ?? [], fn (string $text): bool => trim($text) !== ''))), ...($job !== null && ! $request->has('link') ? [] : ['about' => $input['about'] ?? null, 'link' => $input['link'] ?? null])]];
    }

    /** @return array<string, mixed> */
    private function row(Job $one): array
    {
        return [
            'id' => $one->id, 'title' => $one->title, 'about' => $one->about, 'when' => $one->when(), 'dueOn' => $one->due_on?->toDateString(), 'dueAt' => $one->due_at === null ? null : substr($one->due_at, 0, 5), 'isUrgent' => $one->is_urgent, 'repeats' => $one->repeats,
            'steps' => ['all' => count($one->steps), 'done' => count(array_filter($one->steps, fn (array $step): bool => $step['done']))], 'notes' => (int) $one->getAttribute('notes_count'), 'isAsked' => $one->asked_at !== null, 'doneAt' => $one->done_at?->toIso8601String(),
            'kind' => $one->kind, 'for' => ['id' => $one->for_user_id, 'name' => $one->person->name], 'by' => $one->isGiven() ? $one->giver?->name : ($one->by_user_id === null ? 'SRE' : null),
        ];
    }

    /** @return array<string, mixed> */
    private function whole(User $user, Job $job): array
    {
        $job->loadMissing(['person', 'giver'])->loadCount('notes');
        // A client never gets the address of a page in the office.
        $isOutside = $job->kind === 'client' && $job->for_user_id === $user->id;

        return [...$this->row($job), 'details' => $job->details, 'link' => $isOutside && ! str_starts_with((string) $job->link, '/property/') ? null : $job->link, 'list' => $job->steps, 'mayChange' => $this->book->mayChange($user, $job), 'mayAsk' => $job->for_user_id === $user->id && $job->isGiven(), 'at' => $job->created_at->toIso8601String(),
            'words' => $job->notes()->with('user')->limit(200)->get()->map(fn (Note $one): array => ['id' => $one->id, 'who' => $one->user_id === $user->id ? 'You' : ($one->user->name ?? 'Someone who left'), 'isMine' => $one->user_id === $user->id, 'words' => $one->words, 'at' => $one->created_at->toIso8601String()])->all()];
    }

    /** @return list<array<string, mixed>> how each person of the team stands */
    private function team(User $user, CarbonImmutable $day): array
    {
        $rows = $this->book->open($user)->whereIn('kind', ['team', 'staff'])->toBase()->selectRaw('for_user_id, count(*) filter (where done_at is null) as open, count(*) filter (where done_at is null and due_on < ?) as late, count(*) filter (where done_at >= ?) as done', [$day->toDateString(), now()->subDays(30)])->groupBy('for_user_id')->get();
        $faces = $this->faces->of(array_values($rows->pluck('for_user_id')->map(fn (mixed $id): int => (int) $id)->all()));
        $names = User::query()->whereKey(array_keys($faces))->pluck('name', 'id');

        return array_values($rows->filter(fn (object $one): bool => isset($faces[(int) $one->for_user_id]))->map(fn (object $one): array => ['id' => (int) $one->for_user_id, ...$faces[(int) $one->for_user_id], 'name' => (string) $names[(int) $one->for_user_id], 'open' => (int) $one->open, 'late' => (int) $one->late, 'done' => (int) $one->done])->sortByDesc('late')->values()->all());
    }
}
