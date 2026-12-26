<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Messages\Contracts\OwnLetters;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkflowsController
{
    private const MOST = 25;

    public function __construct(private readonly CurrentRole $current, private readonly Triggers $triggers, private readonly Plan $plan, private readonly Audit $audit) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $role = $this->role();
        $flows = $this->mine($user, $role)->withCount(['runs as month' => fn (Builder $runs) => $runs->where('created_at', '>=', now()->subDays(30))])->withMax('runs as last', 'created_at')->orderByDesc('is_on')->orderBy('name')->get();
        $ids = $flows->pluck('id');
        $since = CarbonImmutable::now('Australia/Melbourne')->subDays(13);
        $sum = Run::query()->whereIn('workflow_id', $ids)->where('created_at', '>=', now()->subDays(30))->toBase()->selectRaw('count(*) as total, coalesce(sum(done), 0) as done, coalesce(sum(saved), 0) as saved')->first();
        $days = Run::query()->whereIn('workflow_id', $ids)->where('created_at', '>=', now()->subDays(14))->toBase()->selectRaw("to_char(created_at at time zone 'Australia/Melbourne', 'YYYY-MM-DD') as at, count(*) as total")->groupBy('at')->pluck('total', 'at');
        $known = $this->triggers->for($user, $role);

        return Inertia::render('workflows/index', [
            'flows' => $flows->map(fn (Workflow $one): array => [...$this->line($one), 'month' => (int) $one->getAttribute('month'), 'last' => $one->getAttribute('last') === null ? null : CarbonImmutable::parse($one->getAttribute('last'))->toIso8601String()]),
            'ready' => array_map(fn (string $key, array $one): array => ['key' => $key, 'name' => $one['name'], 'about' => $one['about'], 'sign' => $one['sign'], 'have' => $flows->contains('name', $one['name'])], array_keys($ready = Ready::for($role->role, $known)), $ready),
            'counts' => ['on' => $flows->where('is_on', true)->count(), 'all' => $flows->count(), 'runs' => (int) ($sum->total ?? 0), 'done' => (int) ($sum->done ?? 0), 'saved' => (int) ($sum->saved ?? 0)],
            'days' => array_map(fn (int $add): array => ['at' => $at = $since->addDays($add)->toDateString(), 'total' => (int) ($days[$at] ?? 0)], range(0, 13)),
            'runs' => Run::query()->with('workflow:id,name')->whereIn('workflow_id', $ids)->orderByDesc('created_at')->limit(12)->get()->map(fn (Run $run): array => $this->run($run)),
            'ai' => app(AiDesk::class)->offer($user, $role->agencyId),
        ]);
    }

    public function create(#[CurrentUser] User $user, Request $request): Response
    {
        $role = $this->role();
        $ready = Ready::for($role->role, $this->triggers->for($user, $role))[(string) $request->query('ready')] ?? null;

        // What AI built from plain words a moment ago. It is shown once.
        $draft = $request->query('from') === 'words' ? $request->session()->pull('workflow.draft') : null;

        if (is_array($draft)) {
            return $this->page($user, $role, null, [...$draft, 'fromWords' => true]);
        }

        return $this->page($user, $role, null, $ready === null ? null : [...array_diff_key($ready, ['roles' => 1, 'words' => 1, 'sign' => 1]), 'about' => $ready['about']]);
    }

    public function edit(#[CurrentUser] User $user, int $id): Response
    {
        return $this->page($user, $this->role(), $this->find($user, $id), null);
    }

    /** Plain words become a workflow. Without AI, the ready ones that look most like it. */
    public function draft(#[CurrentUser] User $user, Request $request, Drafter $drafter): JsonResponse
    {
        $wish = (string) $request->validate(['wish' => ['required', 'string', 'min:8', 'max:600']], ['wish.required' => 'Write what must happen.', 'wish.min' => 'Write a little more.'])['wish'];
        $role = $this->role();
        [$reply, $plan] = $drafter->draft($user, $role, $wish);
        $plan === null || $request->session()->put('workflow.draft', $plan);

        return response()->json(['built' => $plan !== null, 'left' => $reply->left, 'problem' => $reply->problem(), 'like' => $plan === null ? Ready::like($wish, Ready::for($role->role, $this->triggers->for($user, $role))) : []]);
    }

    /** What would have started it in the last 30 days. Nothing is sent. */
    public function try(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $role = $this->role();
        [$plan] = $this->plan->read($user, $role, $request->all());
        $trigger = $this->triggers->for($user, $role)[$plan['trigger']] ?? null;

        if ($trigger === null || $trigger->isClock) {
            return response()->json(['total' => null, 'some' => []]);
        }

        if ($trigger->kind === null) {
            $names = ['sre.joined' => 'people.role-changed', 'sre.live' => 'listing.changed', 'sre.sold' => 'listing.changed', 'sre.paid' => 'billing.paid', 'sre.idea' => 'idea.came'];
            $wants = ['sre.joined' => 'active', 'sre.live' => 'active', 'sre.sold' => 'sold'][$trigger->id] ?? null;
            $total = DB::table('event_log')->where('name', $names[$trigger->id])->where('created_at', '>=', now()->subDays(30))->when($wants !== null, fn ($query) => $query->where('payload->status', $wants))->when($names[$trigger->id] === 'listing.changed', fn ($query) => $query->whereJsonContains('payload->fields', 'status'))->count();

            return response()->json(['total' => $total, 'some' => [], 'about' => $plan['checks'] !== []]);
        }

        $people = $plan['is_team'] && $role->agencyId !== null ? array_keys(app(AgencyDirectory::class)->everyone($role->agencyId)) : [$user->id];
        $found = [];

        foreach (DB::table('alerts')->whereIn('user_id', $people)->where('kind', $trigger->kind->value)->where('created_at', '>=', now()->subDays(30))->orderByDesc('id')->limit(2000)->get(['key', 'title', 'created_at']) as $one) {
            $at = CarbonImmutable::parse($one->created_at)->setTimezone('Australia/Melbourne');
            $trigger->fits($trigger->kind->value, $one->key, $one->title) && Start::fits($plan['checks'], $one->title, $at) && $found[] = ['title' => $one->title, 'at' => $at->toIso8601String()];
        }

        return response()->json(['total' => count($found), 'some' => array_slice($found, 0, 3)]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = $this->role();

        if ($this->mine($user, $role)->count() >= self::MOST) {
            throw ValidationException::withMessages(['name' => 'You have '.self::MOST.' workflows. Remove one first.']);
        }

        $flow = Workflow::query()->create([...$this->read($user, $role, $request), 'user_id' => $user->id, 'role' => $role->role, 'agency_id' => $role->agencyId]);
        $this->audit->record('workflow.added', "workflow:{$flow->id}", after: ['name' => $flow->name, 'trigger' => $flow->trigger]);

        return redirect('/workflows')->with('message', $flow->is_on ? "{$flow->name} is on." : "{$flow->name} is saved. Switch it on when you are ready.");
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $flow = $this->find($user, $id);
        $now = $this->read($user, $this->role(), $request);
        // What waits now follows the old steps, and a new list of steps would not fit it.
        $now['steps'] === $flow->steps || $flow->runs()->whereIn('status', ['ready', 'waiting'])->update(['status' => 'stopped', 'finished_at' => now(), 'due_at' => null]);
        $flow->update($now);
        $this->audit->record('workflow.changed', "workflow:{$id}", after: ['name' => $flow->name, 'trigger' => $flow->trigger]);

        return redirect('/workflows')->with('message', 'Saved.');
    }

    public function switch(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $flow = $this->find($user, $id);

        if ($on) {
            [, $wrong] = $this->plan->read($user, $this->role(), [...$flow->only(['name', 'trigger', 'is_team', 'checks', 'steps']), 'clock' => $flow->clock ?? []]);

            if ($wrong !== []) {
                throw ValidationException::withMessages(['on' => "{$flow->name}: ".reset($wrong).' Open it and change that first.']);
            }
        }

        $flow->update(['is_on' => $on, 'why_off' => null, 'turned_on_at' => $on ? now() : $flow->turned_on_at]);

        return back()->with('message', $on ? "{$flow->name} is on." : "{$flow->name} is off. What waited stops too.");
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $flow = $this->find($user, $id);
        $flow->delete();
        $this->audit->record('workflow.removed', "workflow:{$id}", ['name' => $flow->name]);

        return redirect('/workflows')->with('message', 'Removed.');
    }

    /** @param array<string, mixed>|null $start */
    private function page(User $user, RoleContext $role, ?Workflow $flow, ?array $start): Response
    {
        $known = $this->triggers->for($user, $role);
        $runs = Plan::runs($role) !== null;

        return Inertia::render('workflows/edit', [
            'flow' => $flow === null ? null : [...$this->line($flow), 'checks' => $flow->checks, 'steps' => $flow->steps, 'clock' => $flow->clock],
            'start' => $start,
            'triggers' => array_values(array_map(fn (Trigger $one): array => ['id' => $one->id, 'group' => $one->group, 'label' => $one->label, 'forTeam' => $one->forTeam && $runs, 'canAnswer' => $one->canAnswer, 'isClock' => $one->isClock, 'isNews' => $one->kind !== null, 'canLetter' => in_array($one->id, ['sre.joined', 'sre.paid'], true)], $known)),
            'people' => array_map(fn (string|int $id, string $name): array => ['id' => (string) $id, 'name' => $name], array_keys($people = $this->plan->people($user, $role, null, false)), $people),
            'letters' => $role->role === Role::Admin ? app(OwnLetters::class)->names() : (object) [],
            'runs' => $flow === null ? [] : $flow->runs()->with('workflow:id,name')->orderByDesc('created_at')->limit(20)->get()->map(fn (Run $run): array => $this->run($run)),
            'ai' => app(AiDesk::class)->offer($user, $role->agencyId),
        ]);
    }

    /** @return array<string, mixed> */
    private function read(User $user, RoleContext $role, Request $request): array
    {
        [$plan, $wrong] = $this->plan->read($user, $role, $request->all());

        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }

        $on = $request->boolean('is_on');

        return [...$plan, 'is_on' => $on, 'why_off' => null, 'turned_on_at' => $on ? now() : null];
    }

    /** @return Builder<Workflow> what this person built, in the role they use now */
    private function mine(User $user, RoleContext $role): Builder
    {
        return Workflow::query()->where(['user_id' => $user->id, 'role' => $role->role->value, 'agency_id' => $role->agencyId]);
    }

    private function find(User $user, int $id): Workflow
    {
        return $this->mine($user, $this->role())->findOrFail($id);
    }

    private function role(): RoleContext
    {
        $role = $this->current->get();
        abort_if($role === null || ($role->status !== 'active' && $role->role !== Role::Admin), 403, 'Your role is not open yet.');

        return $role;
    }

    /** @return array<string, mixed> */
    private function line(Workflow $one): array
    {
        return ['id' => $one->id, 'name' => $one->name, 'trigger' => $one->trigger, 'when' => Triggers::all()[$one->trigger]->label ?? '', 'is_team' => $one->is_team, 'on' => $one->is_on, 'whyOff' => $one->why_off, 'does' => array_map(fn (array $step): string => (string) $step['type'], $one->steps)];
    }

    /** @return array<string, mixed> */
    private function run(Run $run): array
    {
        return ['id' => $run->id, 'name' => $run->workflow->name, 'title' => $run->facts['title'], 'link' => $run->facts['link'], 'status' => $run->status, 'due' => $run->due_at?->toIso8601String(), 'at' => $run->created_at->toIso8601String(), 'log' => $run->log];
    }
}
