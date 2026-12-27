<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Models\User;
use App\Modules\Access\Contracts\TeamProtection;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class ShieldController
{
    public function __construct(private readonly Audit $audit) {}

    public function index(Protections $protections, TeamProtection $team, Settings $settings): Response
    {
        $signs = fn (): Builder => DB::table('security_signs')->where('is_drill', false);
        $day = $signs()->where('minute', '>=', now()->subDay())->groupBy('what')->selectRaw('what, sum(times) as times')->pluck('times', 'what')->map(fn (mixed $one): int => (int) $one);
        $before = (int) $signs()->whereIn('what', ['wrong', 'blocked'])->whereBetween('minute', [now()->subDays(2), now()->subDay()])->sum('times');
        $hours = $signs()->whereIn('what', ['wrong', 'blocked'])->where('minute', '>=', now()->startOfHour()->subHours(23))->groupByRaw("date_trunc('hour', minute), what")->selectRaw("date_trunc('hour', minute) as hour, what, sum(times) as times")->get()->groupBy(fn (stdClass $one): string => CarbonImmutable::parse($one->hour, 'UTC')->toIso8601String());
        $slots = array_map(fn (int $ago): CarbonImmutable => now()->toImmutable()->utc()->startOfHour()->subHours($ago), range(23, 0));
        $sum = fn (CarbonImmutable $slot, string $what): int => (int) ($hours->get($slot->toIso8601String())?->firstWhere('what', $what)->times ?? 0);
        $people = $signs()->whereIn('what', ['wrong', 'blocked'])->where('minute', '>=', now()->subDay())->where('who', '!=', '')->groupBy('who')->selectRaw('who, max(user_id) as user_id, sum(times) as times, count(distinct address) as places, max(minute) as last')->orderByRaw('sum(times) desc')->limit(8)->get();
        $names = User::query()->whereKey($people->pluck('user_id')->filter()->all())->pluck('name', 'id');

        return Inertia::render('shield/index', [
            'sums' => ['wrong' => $day->get('wrong', 0), 'blocked' => $day->get('blocked', 0), 'before' => $before, 'devices' => $day->get('new-device', 0) + $day->get('new-place', 0), 'places' => $day->get('new-place', 0), 'notMe' => $day->get('not-me', 0), 'files' => $day->get('bad-file', 0), 'leaked' => $day->get('leaked', 0)],
            'hours' => array_map(fn (CarbonImmutable $slot): array => ['at' => $slot->toIso8601String(), 'wrong' => $sum($slot, 'wrong'), 'blocked' => $sum($slot, 'blocked')], $slots),
            'alerts' => Alarm::query()->with('owner:id,name')->where(fn ($query) => $query->where('state', '!=', 'closed')->orWhere('closed_at', '>', now()->subDays(14)))->orderByRaw("state = 'closed'")->latest('last_at')->limit(30)->get()->map(fn (Alarm $one): array => [
                'id' => $one->id, 'level' => $one->level, 'title' => $one->title, 'words' => $one->words, 'advice' => $one->advice, 'state' => $one->state, 'owner' => $one->owner?->name, 'note' => $one->note, 'practice' => $one->is_drill, 'firstAt' => $one->first_at->toIso8601String(), 'lastAt' => $one->last_at->toIso8601String(), 'userId' => $one->user_id, 'after' => (int) $one->first_at->diffInMinutes($one->created_at),
            ]),
            'addresses' => $signs()->whereIn('what', ['wrong', 'blocked'])->where('minute', '>=', now()->subDay())->where('address', '!=', '')->groupBy('address')->selectRaw('address, sum(times) as times, count(distinct who) as people, max(minute) as last')->orderByRaw('sum(times) desc')->limit(8)->get()->map(fn (stdClass $one): array => ['address' => $one->address, 'times' => (int) $one->times, 'people' => (int) $one->people, 'lastAt' => CarbonImmutable::parse($one->last, 'UTC')->toIso8601String()]),
            'closed' => DB::table('closed_addresses')->where('until', '>', now())->orderBy('until')->get()->map(fn (stdClass $one): array => ['address' => $one->address, 'until' => CarbonImmutable::parse($one->until, 'UTC')->toIso8601String(), 'reason' => $one->reason]),
            'people' => $people->map(fn (stdClass $one): array => ['who' => $one->who, 'userId' => $one->user_id, 'name' => $one->user_id === null ? null : ($names[$one->user_id] ?? null), 'times' => (int) $one->times, 'places' => (int) $one->places, 'lastAt' => CarbonImmutable::parse($one->last, 'UTC')->toIso8601String()]),
            'brakes' => array_map(fn (string $key, array $one): array => ['key' => $key, 'label' => $one[0], 'words' => $one[1], 'on' => $settings->get("shield.stop-{$key}") === true], array_keys(Brakes::ALL), Brakes::ALL), 'protections' => $protections->all(), 'team' => $team->team(),
            'case' => BreachCase::query()->whereNull('closed_at')->latest('id')->first(['id', 'title', 'is_drill']),
        ]);
    }

    public function alert(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['state' => ['required', 'in:looking,closed'], 'reason' => ['required_if:state,closed', 'nullable', 'string', 'min:3', 'max:500']], ['reason.required_if' => 'Write in a few words what it was.']);
        $alarm = Alarm::query()->whereKey($id)->firstOrFail();
        $alarm->update(['state' => $input['state'], 'owner_id' => $user->id, 'note' => $input['reason'] ?? $alarm->note, 'closed_at' => $input['state'] === 'closed' ? now() : null]);
        $this->audit->record('security.alert-'.$input['state'], "alert:{$id}", reason: $input['reason'] ?? null);

        return back()->with('message', $input['state'] === 'closed' ? 'Closed.' : 'It is yours now.');
    }

    public function close(#[CurrentUser] User $user, Request $request, Log $log): RedirectResponse
    {
        $input = $request->validate(['address' => ['required', 'ip'], 'reason' => ['required', 'string', 'min:3', 'max:200']]);
        abort_if($input['address'] === $request->ip(), 422, 'This is your own address.');
        $log->close($input['address'], 1440, $input['reason'], $user->id);
        $this->audit->record('security.address-closed', $input['address'], reason: $input['reason']);

        return back()->with('message', 'Sign-in is closed for this address for a day.');
    }

    public function open(Request $request, Log $log): RedirectResponse
    {
        $address = $request->validate(['address' => ['required', 'ip']])['address'];
        $log->open($address);
        $this->audit->record('security.address-opened', $address);

        return back()->with('message', 'This address can sign in again.');
    }

    /** Stops one part of the site for everyone, or lets it go on. */
    public function brake(Request $request, Settings $settings): RedirectResponse
    {
        $input = $request->validate(['key' => ['required', Rule::in(array_keys(Brakes::ALL))], 'on' => ['required', 'boolean'], 'reason' => ['required_if:on,true', 'nullable', 'string', 'min:3', 'max:300']], ['reason.required_if' => 'Write in a few words why.']);
        $settings->set("shield.stop-{$input['key']}", (bool) $input['on'], $input['reason'] ?? 'The attack is over.');
        $this->audit->record($input['on'] ? 'security.stopped' : 'security.goes-on', "stop:{$input['key']}", reason: $input['reason'] ?? null);

        return back()->with('message', Brakes::ALL[$input['key']][0].': '.($input['on'] ? 'stopped now.' : 'goes on again.'));
    }

    /** Only writes the made-up attack. The clock must find it by itself, as it would a real one. */
    public function practice(Drill $drill): RedirectResponse
    {
        $drill->run();
        $this->audit->record('security.practice', 'attack');

        return back()->with('message', 'The made-up attack has started. The alert should come within two minutes.');
    }

    public function plan(Settings $settings): Response
    {
        $case = BreachCase::query()->whereNull('closed_at')->latest('id')->first();

        return Inertia::render('shield/plan', [
            'people' => array_map(fn (string $key, string $role): array => ['key' => $key, 'role' => $role, 'name' => (string) $settings->get("shield.{$key}")], array_keys(BreachPlan::PEOPLE), BreachPlan::PEOPLE),
            'steps' => array_map(fn (array $step): array => [...$step, 'dueAt' => $case?->known_at->addHours($step['hours'])->toIso8601String(), 'done' => $case->steps[$step['key']] ?? null], BreachPlan::steps()),
            'case' => $case === null ? null : ['id' => $case->id, 'title' => $case->title, 'practice' => $case->is_drill, 'knownAt' => $case->known_at->toIso8601String(), 'endsAt' => $case->known_at->addDays(BreachPlan::DAYS)->toIso8601String(), 'daysLeft' => max(0, (int) ceil(now()->diffInDays($case->known_at->addDays(BreachPlan::DAYS))))],
            'old' => BreachCase::query()->whereNotNull('closed_at')->latest('id')->limit(10)->get()->map(fn (BreachCase $one): array => ['id' => $one->id, 'title' => $one->title, 'practice' => $one->is_drill, 'knownAt' => $one->known_at->toIso8601String(), 'closedAt' => $one->closed_at?->toIso8601String(), 'steps' => count($one->steps)]),
            'days' => BreachPlan::DAYS,
        ]);
    }

    public function start(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['title' => ['required', 'string', 'min:5', 'max:200'], 'practice' => ['required', 'boolean']]);
        abort_if(BreachCase::query()->whereNull('closed_at')->exists(), 409, 'One is open already.');
        $case = BreachCase::query()->create(['title' => $input['title'], 'known_at' => now(), 'started_by' => $user->id, 'is_drill' => $input['practice']]);
        $this->audit->record('security.breach-started', "breach:{$case->id}", after: ['practice' => $case->is_drill], reason: $case->title);

        return back()->with('message', 'The clock runs. Start with the first step.');
    }

    public function step(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['step' => ['required', Rule::in(array_column(BreachPlan::steps(), 'key'))], 'note' => ['required', 'string', 'min:2', 'max:1000']]);
        DB::transaction(function () use ($id, $input, $user): void {
            $case = BreachCase::query()->whereKey($id)->whereNull('closed_at')->lockForUpdate()->firstOrFail();
            // Nothing that was written is lost: a second note goes under the first.
            $old = $case->steps[$input['step']]['note'] ?? null;
            $case->update(['steps' => [...$case->steps, $input['step'] => ['at' => now()->toIso8601String(), 'by' => $user->name, 'note' => $old === null ? $input['note'] : "{$old}\n{$input['note']}"]]]);
        });
        $this->audit->record('security.breach-step', "breach:{$id}", after: ['step' => $input['step']]);

        return back()->with('message', 'Saved.');
    }

    public function finish(Request $request, int $id): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];
        BreachCase::query()->whereKey($id)->whereNull('closed_at')->firstOrFail()->update(['closed_at' => now()]);
        $this->audit->record('security.breach-closed', "breach:{$id}", reason: $reason);

        return back()->with('message', 'Closed. It stays here to read.');
    }
}
