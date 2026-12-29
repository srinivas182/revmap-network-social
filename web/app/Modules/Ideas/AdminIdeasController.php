<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use App\Modules\Watchover\Contracts\FaultLog;
use App\Platform\Answers\Best;
use App\Platform\Answers\Fact;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use App\Platform\Support\Scrub;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: read, find the same one twice, move it on, and thank people when it is live. */
final class AdminIdeasController
{
    public function __construct(private readonly CurrentRole $current, private readonly Desk $desk, private readonly Fixes $fixes) {}

    public function index(Request $request): Response
    {
        $show = Step::tryFrom((string) $request->query('show')) ?? Step::New;
        $kind = in_array($request->query('kind'), array_keys(Idea::KINDS), true) ? (string) $request->query('kind') : null;
        $isByScore = $request->query('sort') === 'score';
        $first = fn (): Builder => $this->mine()->whereNull('first_id');
        $counts = $first()->toBase()->selectRaw('step, count(*) as total')->groupBy('step')->pluck('total', 'step');
        $rows = $first()->with('user:id,name')->where('step', $show->value)->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind))->when($show->isOver(), fn (Builder $query) => $query->orderByDesc('stepped_at'), fn (Builder $query) => $query->orderByRaw("kind = 'security' desc, back_at is not null desc")->when($isByScore, fn (Builder $some) => $some->orderByRaw('score desc nulls first')))->orderBy('id', $isByScore ? 'asc' : 'desc')->simplePaginate(30)->withQueryString();
        $times = Idea::query()->toBase()->whereIn('first_id', array_map(fn (Idea $one): int => $one->id, $rows->items()))->selectRaw('first_id, count(*) as total')->groupBy('first_id')->pluck('total', 'first_id');
        $days = Idea::query()->toBase()->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $live = Idea::query()->toBase()->where('step', 'live')->where('stepped_at', '>=', now()->subDays(90))->selectRaw('count(*) filter (where first_id is null) as total, percentile_cont(0.5) within group (order by extract(epoch from stepped_at - created_at)) as wait')->firstOrFail();

        $packs = Pack::query()->with('user:id,name')->whereNotNull('path')->when(! $this->maySecurity(), fn (Builder $query) => $query->where('is_private', false))->orderByDesc('id')->limit(5)->get();

        return Inertia::render('ideas/admin', [
            'packs' => $packs->map(fn (Pack $one): array => ['id' => $one->id, 'total' => count($one->ideas), 'who' => $one->user->name ?? 'Someone', 'at' => $one->created_at->toIso8601String(), 'size' => $one->size, 'opened' => $one->opened, 'isPrivate' => $one->is_private]),
            'readers' => User::query()->where('is_staff', true)->orderBy('name')->get()->filter(fn (User $one): bool => $one->staff_areas === null || in_array(StaffArea::Ideas->value, $one->staff_areas, true))->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->name, 'every' => (int) (Summary::query()->whereKey($one->id)->value('every') ?? 0)])->values(),
            'every' => Summary::EVERY,
            'show' => $show->value, 'sort' => $isByScore ? 'score' : 'new', 'kind' => $kind, 'kinds' => Idea::KINDS, 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl(),
            'steps' => array_map(fn (Step $one): array => ['key' => $one->value, 'label' => $one->label(), 'total' => (int) ($counts[$one->value] ?? 0)], Step::cases()),
            'ideas' => array_map(fn (Idea $one): array => ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title, 'who' => self::who($one), 'role' => $one->kind === 'fault' ? 'a fault' : (Role::tryFrom($one->role)?->label() ?? $one->role), 'people' => 1 + (int) ($times[$one->id] ?? 0), 'maybeSame' => $one->like_id !== null, 'score' => $one->score, 'why' => $one->score_why, 'level' => $one->level, 'back' => $one->back_at !== null, 'until' => $one->watch_until?->toIso8601String(), 'at' => $one->created_at->toIso8601String()], $rows->items()),
            'numbers' => ['came' => Idea::query()->where('created_at', '>=', now()->subDays(30))->count(), 'live' => (int) $live->total, 'wait' => $live->wait === null ? null : (int) round((float) $live->wait / 86400), 'credits' => (int) Thanks::query()->sum('credits'), 'wall' => Thanks::query()->where('wall', 'yes')->count(), 'unscored' => $first()->whereIn('step', ['new', 'looking', 'planned', 'building'])->whereNull('score')->count(), 'faults' => $first()->where('kind', 'fault')->whereNotIn('step', ['live', 'notnow'])->count(), 'back' => $first()->whereNotNull('back_at')->count()],
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
        ]);
    }

    public function show(FaultLog $log, int $id): Response|RedirectResponse
    {
        $idea = $this->find($id);

        if ($idea->first_id !== null) {
            return redirect("/admin/ideas/{$idea->first_id}");
        }

        $others = $this->mine()->whereNull('first_id')->whereKeyNot($idea->id)->where('step', '<>', 'live')->when(! $idea->isPrivate(), fn (Builder $query) => $query->where('kind', '<>', 'security'))->orderByDesc('id')->limit(300)->get()->keyBy('id');
        $byWords = array_map(fn (Fact $one): int => (int) $one->href, Best::of($idea->title, array_values($others->map(fn (Idea $one): Fact => new Fact($one->title, $one->words, (string) $one->id))->all()), 4));
        $close = array_values(array_unique(array_filter([$idea->like_id !== null && $others->has($idea->like_id) ? $idea->like_id : null, ...$byWords])));

        return Inertia::render('ideas/show', [
            'idea' => [...self::told($idea), 'step' => $idea->step->value, 'label' => $idea->step->label(), 'answer' => $idea->answer, 'liveOn' => $idea->live_on?->toDateString(), 'isPrivate' => $idea->isPrivate(), 'isIdea' => $idea->isIdea(), 'severity' => $idea->severity, 'helps' => $idea->helps, 'work' => $idea->work, 'score' => $idea->score, 'why' => $idea->score_why, 'level' => $idea->level,
                'prize' => $idea->level === null ? null : $this->desk->credits($idea->level), 'ship' => $idea->ship === null ? null : ['words' => $idea->ship['words'], 'page' => $idea->ship['page'], 'version' => $idea->ship['version'], 'by' => $idea->ship['by']], 'shippedAt' => $idea->shipped_at?->toIso8601String(), 'until' => $idea->watch_until?->toIso8601String(), 'backAt' => $idea->back_at?->toIso8601String(), 'backWhy' => $idea->back_why],
            'guess' => $idea->isIdea() || $idea->severity !== null ? null : Score::guess($idea), 'severities' => Idea::SEVERITIES, 'log' => $log->of($idea->id), 'near' => $idea->kind === 'fault' || $idea->page === null ? [] : $log->near((string) Scrub::page($idea->page), $idea->created_at),
            'same' => $idea->same()->reject(fn (Idea $one): bool => $one->id === $idea->id)->map(self::told(...))->values(),
            'close' => array_map(fn (int $one): array => ['id' => $one, 'title' => $others->firstOrFail('id', $one)->title, 'step' => $others->firstOrFail('id', $one)->step->label(), 'byAi' => $one === $idea->like_id], $close),
            'thanks' => Thanks::query()->with('user:id,name')->where('idea_id', $idea->id)->orderBy('id')->get()->map(fn (Thanks $one): array => ['id' => $one->id, 'name' => $one->user->name, 'credits' => $one->credits, 'wall' => $one->wall, 'seen' => $one->seen_at !== null]),
            'steps' => array_map(fn (Step $one): array => ['key' => $one->value, 'label' => $one->label()], [Step::Looking, Step::Planned, Step::Building, Step::NotNow]),
            'ready' => Desk::WORDS, 'today' => now('Australia/Melbourne')->toDateString(), 'signature' => $this->desk->signature(),
        ]);
    }

    public function move(Request $request, int $id): RedirectResponse
    {
        $idea = $this->find($id);
        abort_if($idea->step === Step::Live, 409);
        $input = $request->validate(['step' => ['required', Rule::in(['looking', 'planned', 'building', 'notnow'])], 'answer' => ['nullable', Rule::requiredIf($request->input('step') === 'notnow'), 'string', 'max:600']], ['answer.required' => 'Tell them why, in a sentence.']);
        $this->desk->move($idea, Step::from($input['step']), $input['answer'] ?? null);

        return back()->with('message', 'Saved. They see it now.');
    }

    public function same(Request $request, int $id): RedirectResponse
    {
        $idea = $this->find($id);
        $other = $this->find((int) $request->validate(['other' => ['required', 'integer', 'different:id']])['other']);
        abort_if($idea->step === Step::Live || $other->step === Step::Live || $idea->id === $other->id, 409);
        // A private report never lands beside a public one, where more people can read it.
        abort_if($idea->isPrivate() !== $other->isPrivate(), 409);
        $late = $idea->id > $other->id ? $idea : $other;
        $early = $late->id === $idea->id ? $other : $idea;
        $this->desk->join($idea, $other);
        $this->desk->tellJoined($late);
        $lead = $this->find($late->refresh()->first_id ?? $early->id);

        // Someone still sees it after we said that it was fixed.
        if ($lead->step === Step::Checking && $lead->shipped_at?->lt($late->created_at) === true) {
            $this->fixes->reopen($lead, 'Someone told us again, after the fix went live.');
        }

        return redirect('/admin/ideas/'.min($idea->first_id ?? $idea->id, $other->first_id ?? $other->id))->with('message', 'They are one now.');
    }

    public function live(Request $request, int $id): RedirectResponse
    {
        $idea = $this->find($id);
        abort_if($idea->step === Step::Live, 409);
        throw_if($idea->level === null, ValidationException::withMessages(['message' => 'Give it a score first. The score decides the credits.']));
        $input = $request->validate(['message' => ['required', 'string', 'min:10', 'max:300'], 'on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Australia/Melbourne')->toDateString()]], ['message.required' => 'Write a sentence to thank them.', 'on.before_or_equal' => 'Thank people when it is live, not before.']);
        $people = $this->desk->thank($idea, trim($input['message']), CarbonImmutable::parse($input['on']));

        return back()->with('message', $people === 1 ? 'It is live, and we thanked one person.' : "It is live, and we thanked {$people} people.");
    }

    public function score(Request $request, int $id): RedirectResponse
    {
        $idea = $this->find($id);
        abort_if($idea->step === Step::Live, 409);
        $input = $request->validate($idea->isIdea() ? ['helps' => ['required', 'integer', 'between:1,3'], 'work' => ['required', 'integer', 'between:1,3']] : ['severity' => ['required', Rule::in(array_keys(Idea::SEVERITIES))]]);
        $this->desk->score($idea, $input['severity'] ?? null, isset($input['helps']) ? (int) $input['helps'] : null, isset($input['work']) ? (int) $input['work'] : null);

        return back()->with('message', "The score is {$idea->refresh()->score}.");
    }

    /** For a change that brought no file of its own. From here it goes the same way: watched, then thanked. */
    public function ship(Request $request, int $id): RedirectResponse
    {
        $idea = $this->find($id);
        abort_if(in_array($idea->step, [Step::Live, Step::Checking], true), 409);
        $input = $request->validate(['words' => ['required', 'string', 'min:5', 'max:300'], 'page' => ['nullable', 'string', 'max:200', 'regex:~^/(?!/)[^\s]*$~'], 'sees' => ['nullable', 'string', 'max:200']], ['page.regex' => 'Write the page from the first slash, such as /search.']);
        $this->fixes->ship($idea, $input['words'], $input['page'] ?? null, $input['sees'] ?? null, 'by-hand-'.now()->timestamp, (string) $request->user()?->name);

        return back()->with('message', 'We watch it now. When it holds, they are thanked by themselves.');
    }

    public function apart(int $id): RedirectResponse
    {
        $idea = $this->find($id);
        abort_if($idea->first_id === null || $idea->step === Step::Live, 409);
        $this->desk->apart($idea);

        return redirect("/admin/ideas/{$idea->id}")->with('message', 'It stands alone again.');
    }

    /** Who gets the summary, and how often. */
    public function readers(Request $request, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['user' => ['required', 'integer'], 'every' => ['required', 'integer', Rule::in([0, ...array_keys(Summary::EVERY)])]]);
        $user = User::query()->where('is_staff', true)->findOrFail((int) $input['user']);
        abort_unless($user->staff_areas === null || in_array(StaffArea::Ideas->value, $user->staff_areas, true), 409);
        (int) $input['every'] === 0 ? Summary::query()->whereKey($user->id)->delete() : Summary::query()->updateOrCreate(['user_id' => $user->id], ['every' => (int) $input['every']]);
        $audit->record('ideas.summary-changed', "user:{$user->id}", after: ['every' => (int) $input['every']]);

        return back()->with('message', (int) $input['every'] === 0 ? "{$user->name} gets no summary." : "{$user->name} gets the summary.");
    }

    public function picture(Pictures $pictures, int $id): HttpResponse
    {
        return $pictures->open($this->find($id));
    }

    private function find(int $id): Idea
    {
        return $this->mine()->with('user')->findOrFail($id);
    }

    private function maySecurity(): bool
    {
        return $this->current->get()?->can(StaffArea::Health) === true;
    }

    /**
     * Security reports are only for the people who look after the platform.
     *
     * @return Builder<Idea>
     */
    private function mine(): Builder
    {
        return Idea::query()->when(! $this->maySecurity(), fn (Builder $query) => $query->where('kind', '<>', 'security'));
    }

    private static function who(Idea $one): string
    {
        return $one->user->name ?? ($one->kind === 'fault' ? 'Our monitor' : 'Someone who left');
    }

    /** @return array<string, mixed> */
    private static function told(Idea $one): array
    {
        return ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title, 'words' => $one->words, 'page' => $one->page, 'device' => $one->device, 'picture' => $one->picture !== null, 'who' => self::who($one), 'whoId' => $one->user_id, 'role' => $one->kind === 'fault' ? 'a fault' : (Role::tryFrom($one->role)?->label() ?? $one->role), 'at' => $one->created_at->toIso8601String()];
    }
}
