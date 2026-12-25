<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** AI credits: what is left, who used them, and a limit for each person. */
final class CreditsController
{
    public function __construct(private readonly Credits $credits, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, AgencyDirectory $directory, Till $till): Response
    {
        $agency = $this->current->get()?->agencyId;
        $purse = $this->credits->purse($user, $agency);
        $sees = $this->isOwner() || $agency === null;
        $uses = fn () => DB::table('ai_uses')->where('purse_id', $purse->id)->where('status', '<>', 'returned')->when(! $sees, fn ($query) => $query->where('user_id', $user->id));
        $spent = fn () => $uses()->where('task', '<>', 'added')->where('created_at', '>=', Credits::monthStart());
        $byPerson = $spent()->selectRaw('user_id, -sum(free + extra) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $days = $uses()->where('task', '<>', 'added')->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, -sum(free + extra) as total')->groupBy('day')->pluck('total', 'day');
        $limits = DB::table('ai_limits')->where('purse_id', $purse->id)->pluck('month_limit', 'user_id');
        $names = $agency === null ? [$user->id => $user->name] : $directory->everyone($agency);

        return Inertia::render('assistant/credits', [
            'packs' => $till->isOpen($user) && ($this->maySpend()) ? array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'credits' => (int) $one['rule']['credits'], 'price' => $one['from']], $till->shelf('credits')) : [],
            'free' => $purse->free, 'extra' => $purse->extra, 'freeEachMonth' => $this->credits->freeEachMonth($agency !== null), 'used' => (int) $byPerson->sum(), 'renews' => now('Australia/Melbourne')->addMonthNoOverflow()->startOfMonth()->toDateString(),
            'on' => $this->credits->isOn($user), 'shared' => $agency !== null, 'mayManage' => $this->isOwner(), 'asked' => $purse->asked_at !== null, 'myLimit' => $limits[$user->id] ?? null,
            'tasks' => array_map(fn (Task $task): array => ['label' => $task->label(), 'cost' => $this->credits->costs()[$task->value], 'used' => (int) $spent()->where('task', $task->value)->count()], Task::paid()),
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'people' => ! $this->isOwner() ? [] : collect($names)->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name, 'used' => (int) ($byPerson[$id] ?? 0), 'limit' => $limits[$id] ?? null])->values(),
            'history' => $uses()->latest('id')->limit(25)->get()->map(fn (stdClass $one): array => ['id' => $one->id, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'what' => $one->task === 'added' ? ($one->extra < 0 ? 'Credits given' : 'Credits added') : (Task::tryFrom($one->task)?->label() ?? $one->task), 'who' => $one->task === 'added' ? ($one->note ?? '') : ($names[$one->user_id] ?? 'Someone who has left'), 'credits' => $one->free + $one->extra]),
        ]);
    }

    public function limit(Request $request, #[CurrentUser] User $user, AgencyDirectory $directory, int $person): RedirectResponse
    {
        abort_unless($this->isOwner(), 403);
        $agency = (int) $this->current->get()?->agencyId;
        abort_unless(isset($directory->everyone($agency)[$person]), 404);
        $limit = $request->validate(['limit' => ['nullable', 'integer', 'min:0', 'max:100000']])['limit'];
        $key = ['purse_id' => $this->credits->purse($user, $agency)->id, 'user_id' => $person];
        $limit === null ? DB::table('ai_limits')->where($key)->delete() : DB::table('ai_limits')->updateOrInsert($key, ['month_limit' => $limit]);

        return back()->with('message', 'Saved.');
    }

    public function buy(#[CurrentUser] User $user, Request $request, Till $till): HttpResponse
    {
        abort_unless($this->maySpend(), 403);
        $pack = (int) $request->validate(['pack' => ['required', 'integer', Rule::in(array_column($till->shelf('credits'), 'id'))]])['pack'];

        return Inertia::location($till->buy($user, $this->current->get(), [new Order($pack, null, 'extra AI credits')], '/ai-credits'));
    }

    /** While buying online is closed, SRE adds credits. */
    public function more(#[CurrentUser] User $user): RedirectResponse
    {
        $agency = $this->current->get()?->agencyId;
        abort_unless($agency === null || $this->isOwner(), 403);
        $this->credits->purse($user, $agency)->update(['asked_at' => now()]);

        return back()->with('message', 'We have your request and will be in touch.');
    }

    /** The agency shares its credits, so the agency pays. */
    private function maySpend(): bool
    {
        $role = $this->current->get();

        return $role !== null && ($role->agencyId === null ? $role->can(Permission::Billing) : $role->maySpend());
    }

    private function isOwner(): bool
    {
        return $this->current->get()?->role === Role::Agency;
    }
}
