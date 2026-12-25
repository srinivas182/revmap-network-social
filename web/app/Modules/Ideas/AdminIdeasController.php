<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Answers\Best;
use App\Platform\Answers\Fact;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: read, find the same one twice, move it on, and thank people when it is live. */
final class AdminIdeasController
{
    public function __construct(private readonly CurrentRole $current, private readonly Desk $desk) {}

    public function index(Request $request): Response
    {
        $show = Step::tryFrom((string) $request->query('show')) ?? Step::New;
        $kind = in_array($request->query('kind'), array_keys(Idea::KINDS), true) ? (string) $request->query('kind') : null;
        $first = fn (): Builder => $this->mine()->whereNull('first_id');
        $counts = $first()->toBase()->selectRaw('step, count(*) as total')->groupBy('step')->pluck('total', 'step');
        $rows = $first()->with('user:id,name')->where('step', $show->value)->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind))->orderByRaw("kind = 'security' desc")->orderBy($show->isOver() ? 'stepped_at' : 'created_at', $show->isOver() ? 'desc' : 'asc')->orderBy('id')->simplePaginate(30)->withQueryString();
        $times = Idea::query()->toBase()->whereIn('first_id', array_map(fn (Idea $one): int => $one->id, $rows->items()))->selectRaw('first_id, count(*) as total')->groupBy('first_id')->pluck('total', 'first_id');
        $days = Idea::query()->toBase()->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $live = Idea::query()->toBase()->where('step', 'live')->where('stepped_at', '>=', now()->subDays(90))->selectRaw('count(*) filter (where first_id is null) as total, percentile_cont(0.5) within group (order by extract(epoch from stepped_at - created_at)) as wait')->firstOrFail();

        return Inertia::render('ideas/admin', [
            'show' => $show->value, 'kind' => $kind, 'kinds' => Idea::KINDS, 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl(),
            'steps' => array_map(fn (Step $one): array => ['key' => $one->value, 'label' => $one->label(), 'total' => (int) ($counts[$one->value] ?? 0)], Step::cases()),
            'ideas' => array_map(fn (Idea $one): array => ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title, 'who' => $one->user->name ?? 'Someone who left', 'role' => Role::tryFrom($one->role)?->label() ?? $one->role, 'people' => 1 + (int) ($times[$one->id] ?? 0), 'maybeSame' => $one->like_id !== null, 'at' => $one->created_at->toIso8601String()], $rows->items()),
            'numbers' => ['came' => Idea::query()->where('created_at', '>=', now()->subDays(30))->count(), 'live' => (int) $live->total, 'wait' => $live->wait === null ? null : (int) round((float) $live->wait / 86400), 'credits' => (int) Thanks::query()->sum('credits'), 'wall' => Thanks::query()->where('wall', 'yes')->count()],
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
        ]);
    }

    public function show(int $id): Response|RedirectResponse
    {
        $idea = $this->find($id);

        if ($idea->first_id !== null) {
            return redirect("/admin/ideas/{$idea->first_id}");
        }

        $others = $this->mine()->whereNull('first_id')->whereKeyNot($idea->id)->where('step', '<>', 'live')->when(! $idea->isPrivate(), fn (Builder $query) => $query->where('kind', '<>', 'security'))->orderByDesc('id')->limit(300)->get()->keyBy('id');
        $byWords = array_map(fn (Fact $one): int => (int) $one->href, Best::of($idea->title, array_values($others->map(fn (Idea $one): Fact => new Fact($one->title, $one->words, (string) $one->id))->all()), 4));
        $close = array_values(array_unique(array_filter([$idea->like_id !== null && $others->has($idea->like_id) ? $idea->like_id : null, ...$byWords])));

        return Inertia::render('ideas/show', [
            'idea' => [...self::told($idea), 'step' => $idea->step->value, 'label' => $idea->step->label(), 'answer' => $idea->answer, 'size' => $idea->size, 'liveOn' => $idea->live_on?->toDateString(), 'isPrivate' => $idea->isPrivate()],
            'same' => $idea->same()->reject(fn (Idea $one): bool => $one->id === $idea->id)->map(self::told(...))->values(),
            'close' => array_map(fn (int $one): array => ['id' => $one, 'title' => $others->firstOrFail('id', $one)->title, 'step' => $others->firstOrFail('id', $one)->step->label(), 'byAi' => $one === $idea->like_id], $close),
            'thanks' => Thanks::query()->with('user:id,name')->where('idea_id', $idea->id)->orderBy('id')->get()->map(fn (Thanks $one): array => ['id' => $one->id, 'name' => $one->user->name, 'credits' => $one->credits, 'wall' => $one->wall, 'seen' => $one->seen_at !== null]),
            'steps' => array_map(fn (Step $one): array => ['key' => $one->value, 'label' => $one->label()], [Step::Looking, Step::Planned, Step::Building, Step::NotNow]),
            'sizes' => array_map(fn (string $size): array => ['key' => $size, 'label' => ucfirst($size), 'credits' => $this->desk->credits($size)], array_keys(Desk::SIZES)), 'today' => now('Australia/Melbourne')->toDateString(), 'signature' => $this->desk->signature(),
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
        $this->desk->join($idea, $other);

        return redirect('/admin/ideas/'.min($idea->first_id ?? $idea->id, $other->first_id ?? $other->id))->with('message', 'They are one now.');
    }

    public function live(Request $request, int $id): RedirectResponse
    {
        $idea = $this->find($id);
        abort_if($idea->step === Step::Live, 409);
        $input = $request->validate(['size' => ['required', Rule::in(array_keys(Desk::SIZES))], 'message' => ['required', 'string', 'min:10', 'max:300'], 'on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Australia/Melbourne')->toDateString()]], ['message.required' => 'Write a sentence to thank them.', 'on.before_or_equal' => 'Thank people when it is live, not before.']);
        $people = $this->desk->thank($idea, $input['size'], trim($input['message']), CarbonImmutable::parse($input['on']));

        return back()->with('message', $people === 1 ? 'It is live, and we thanked one person.' : "It is live, and we thanked {$people} people.");
    }

    public function picture(Pictures $pictures, int $id): HttpResponse
    {
        return $pictures->open($this->find($id));
    }

    private function find(int $id): Idea
    {
        return $this->mine()->with('user')->findOrFail($id);
    }

    /**
     * Security reports are only for the people who look after the platform.
     *
     * @return Builder<Idea>
     */
    private function mine(): Builder
    {
        return Idea::query()->when($this->current->get()?->can(StaffArea::Health) !== true, fn (Builder $query) => $query->where('kind', '<>', 'security'));
    }

    /** @return array<string, mixed> */
    private static function told(Idea $one): array
    {
        return ['id' => $one->id, 'kind' => $one->kind, 'title' => $one->title, 'words' => $one->words, 'page' => $one->page, 'device' => $one->device, 'picture' => $one->picture !== null, 'who' => $one->user->name ?? 'Someone who left', 'whoId' => $one->user_id, 'role' => Role::tryFrom($one->role)?->label() ?? $one->role, 'at' => $one->created_at->toIso8601String()];
    }
}
