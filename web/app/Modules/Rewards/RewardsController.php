<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Audit\Audit;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\SecondPerson;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Admin: every reward, who earned it and why. */
final class RewardsController
{
    public function index(Request $request): Response
    {
        $show = array_key_exists($key = (string) $request->string('show'), Reward::STATES) && $key !== 'divided' ? $key : 'check';
        $page = Reward::query()->with(['source.rewards', 'user:id,name'])->where('status', $show)->when($show === 'waiting', fn ($query) => $query->orderByRaw('ready_on asc nulls last'))->orderByDesc('id')->paginate(30)->withQueryString();
        $left = DB::raw('sum(amount - back) as money, count(*) as total');
        $states = Reward::query()->toBase()->where('status', '<>', 'divided')->select('status', $left)->groupBy('status')->get()->keyBy('status');
        $start = CarbonImmutable::now('Australia/Melbourne')->startOfWeek()->subWeeks(11);
        $weeks = Reward::query()->toBase()->join('reward_sources', 'reward_sources.id', '=', 'source_id')->where('status', '<>', 'divided')->where('paid_at', '>=', $start)
            ->selectRaw("to_char(date_trunc('week', paid_at at time zone 'Australia/Melbourne'), 'YYYY-MM-DD') as week, coalesce(sum(rewards.amount - rewards.back) filter (where status in ('kept', 'cancelled')), 0) as sre, coalesce(sum(rewards.amount - rewards.back) filter (where status not in ('kept', 'cancelled')), 0) as people")->groupBy('week')->get()->keyBy('week');

        return Inertia::render('rewards/admin', [
            'show' => $show, 'states' => array_map(fn (string $key): array => ['key' => $key, 'label' => Reward::STATES[$key], 'money' => (int) ($states[$key]->money ?? 0), 'total' => (int) ($states[$key]->total ?? 0)], ['check', 'waiting', 'ready', 'cancelled', 'kept']),
            'weeks' => array_map(function (int $ahead) use ($start, $weeks): array {
                $at = $start->addWeeks($ahead)->toDateString();

                return ['at' => $at, 'sre' => (int) ($weeks[$at]->sre ?? 0), 'people' => (int) ($weeks[$at]->people ?? 0)];
            }, range(0, 11)),
            'who' => Reward::query()->toBase()->whereNotNull('user_id')->whereIn('status', ['waiting', 'check', 'ready'])->selectRaw('who, sum(amount - back) as value')->groupBy('who')->orderByDesc('value')->get()->map(fn (stdClass $one): array => ['label' => Who::from($one->who)->label(), 'value' => (int) round($one->value / 100)]),
            'rewards' => array_map(self::card(...), $page->items()), 'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(), 'rules' => RewardRule::query()->where('status', 'live')->count(),
        ]);
    }

    public function show(OpenTimes $homes, Equal $equal, ShareTrail $trail, Receipts $receipts, int $id): Response
    {
        $reward = Reward::query()->with(['source.rule', 'source.rewards.user:id,name', 'source.rewards.source', 'user:id,name,email,phone,created_at', 'decider:id,name'])->findOrFail($id);
        $source = $reward->source;
        $line = collect($receipts->find($source->bill_id)->lines ?? [])->firstWhere('id', $source->line_id);
        $names = [];
        $brought = $source->kind === 'listing' && $source->subject_id !== null ? $trail->forHome($source->subject_id) : [];

        foreach (User::query()->whereKey(collect($brought)->flatMap(fn (Brought $one): array => array_column($one->shares, 'user'))->unique())->get(['id', 'name']) as $one) {
            $names[$one->id] = $one->name;
        }

        // The ones who came furthest first. Who they are stays with the agent.
        usort($brought, fn (Brought $a, Brought $b): int => array_search($b->step, Brought::STEPS, true) <=> array_search($a->step, Brought::STEPS, true));

        $isFree = $reward->status === 'check' && $reward->user_id === null && in_array('nobody', $reward->flags, true);

        return Inertia::render('rewards/show', [
            'equal' => $isFree ? $equal->plan($reward) : null,
            'reward' => [...self::card($reward), 'reason' => $reward->reason, 'decider' => $reward->decider?->name, 'decidedAt' => $reward->decided_at?->toIso8601String(), 'why' => $reward->why, 'email' => $reward->user?->email, 'since' => $reward->user?->created_at->toIso8601String(), 'asked' => $reward->asked_at !== null && $reward->asked_done_at === null ? $reward->asked_words : null, 'pot' => $reward->who === Who::Sharer && $reward->user_id === null],
            'signs' => array_map(fn (string $flag): array => ['title' => Checks::SIGNS[$flag][0] ?? $flag, 'words' => Checks::SIGNS[$flag][1] ?? ''], $reward->flags),
            'source' => ['about' => $source->about, 'bill' => $source->bill_id, 'paidAt' => $source->paid_at->toIso8601String(), 'amount' => $source->amount, 'back' => $source->shown($source->back), 'full' => $source->full(), 'withGst' => $source->withGst(), 'net' => $line['net'] ?? null, 'gross' => $line['gross'] ?? null, 'home' => $source->kind === 'listing' ? $homes->home((int) $source->subject_id)?->link : null],
            'rule' => ['id' => $source->rule_id, 'name' => $source->rule->name, 'version' => $source->rule->version, 'words' => $source->read()->words($source->rule->kind, $source->rule->part)],
            'parts' => $source->rewards->where('status', '<>', 'divided')->values()->map(self::card(...)),
            'brought' => array_map(fn (Brought $one): array => ['person' => $one->person, 'step' => $one->step, 'at' => $one->at->toIso8601String(), 'shares' => array_map(fn (array $share): array => ['name' => $names[$share['user']] ?? 'A closed account', 'at' => $share['at']->toIso8601String(), 'own' => $share['own']], $one->shares)], array_slice($brought, 0, 50)), 'more' => max(0, count($brought) - 50),
        ]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Engine $engine, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.required' => 'Write why. The history keeps it.']);
        $reward = Reward::query()->with('source')->where('status', 'check')->findOrFail($id);
        abort_if($reward->user_id === $user->id || $reward->source->user_id === $user->id, 403, 'This is about you, so another person must decide.');
        $engine->decide($reward, (bool) $input['ok'], $input['reason'], $user);
        $audit->record($input['ok'] ? 'reward.agreed' : 'reward.refused', "reward:{$id}", after: ['money' => Reward::money($reward->left()), 'signs' => $reward->flags], reason: $input['reason']);

        return redirect('/admin/rewards')->with('message', $input['ok'] ? 'Done.' : 'This reward is cancelled.');
    }

    /** Nobody did marketing that counts: people whose link was opened, and groups near the home, get the same part each. */
    public function give(#[CurrentUser] User $user, Request $request, Engine $engine, Equal $equal, GroupAccounts $groups, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['who' => ['required', 'array', 'min:1', 'max:'.Equal::PEOPLE], 'who.*' => ['integer', 'distinct'], 'reason' => ['required', 'string', 'min:3', 'max:300']], ['who.required' => 'Choose at least one.', 'who.max' => 'Choose '.Equal::PEOPLE.' at most.', 'reason.required' => 'Write why. The history keeps it.']);
        $reward = Reward::query()->with('source')->where('status', 'check')->whereNull('user_id')->findOrFail($id);
        abort_unless(in_array('nobody', $reward->flags, true), 404);
        abort_if($reward->source->user_id === $user->id, 403, 'This is about you, so another person must decide.');
        $plan = $equal->plan($reward);
        $known = array_column($plan['people'], 'name', 'id') + array_column($plan['groups'], 'name', 'account');
        $chosen = array_values(array_intersect(array_map(intval(...), $input['who']), array_keys($known)));
        abort_if(count($chosen) !== count($input['who']), 404);

        if (count($chosen) > $plan['most']) {
            throw ValidationException::withMessages(['who' => "Choose {$plan['most']} at most, so each part is worth it."]);
        }

        abort_if(in_array($user->id, $chosen, true) || array_intersect($chosen, $groups->managed($user->id)) !== [], 403, 'This is for you or your group, so another person must decide.');
        $people = array_values(array_intersect($chosen, array_column($plan['people'], 'id')));
        $engine->give($reward, $people, array_values(array_diff($chosen, $people)), $input['reason'], $user);
        $names = array_values(array_intersect_key($known, array_flip($chosen)));
        $audit->record('reward.given', "reward:{$id}", after: ['money' => Reward::money($reward->left()), 'to' => $names], reason: $input['reason']);

        return redirect('/admin/rewards')->with('message', 'Done. The bonus is in the wallet of '.Arr::join($names, ', ', ' and ').'.');
    }

    /** The member asked to look again at a no. Another person than the first one decides, when there is one. */
    public function again(#[CurrentUser] User $user, Request $request, Engine $engine, SecondPerson $second, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.required' => 'Write why. The person reads this.']);
        $reward = Reward::query()->with('source')->where('status', 'cancelled')->whereNotNull('asked_at')->whereNull('asked_done_at')->findOrFail($id);
        abort_if($reward->user_id === $user->id || $reward->source->user_id === $user->id, 403, 'This is about you, so another person must decide.');
        abort_if($reward->decided_by === $user->id && $second->isNeeded($user, StaffArea::Money), 403, 'You said no the first time, so another person must look.');
        $engine->again($reward, (bool) $input['ok'], $input['reason'], $user);
        $audit->record($input['ok'] ? 'reward.agreed-again' : 'reward.refused-again', "reward:{$id}", after: ['money' => Reward::money($reward->left())], reason: $input['reason']);

        return redirect('/admin/rewards')->with('message', 'Done. We told them.');
    }

    /** The agent forgot to say who bought it, and told SRE. */
    public function buyer(Request $request, ShareTrail $trail, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['person' => ['required', 'string', 'regex:/^(lead|visit):\d+$/'], 'reason' => ['required', 'string', 'min:3', 'max:300']]);
        $home = (int) Reward::query()->with('source')->where('status', 'check')->findOrFail($id)->source->subject_id;
        $trail->follow($home, 'bought', $input['person']);
        $audit->record('reward.buyer-named', "reward:{$id}", after: ['person' => $input['person']], reason: $input['reason']);

        return back()->with('message', 'Saved. Now press Agree to divide it.');
    }

    /** @return array<string, mixed> */
    public static function card(Reward $reward): array
    {
        return ['id' => $reward->id, 'who' => $reward->who->label(), 'name' => $reward->user?->name, 'about' => $reward->source->about, 'share' => $reward->who === Who::Sre && $reward->source->withGst() ? 'The rest, after GST' : Terms::percent($reward->share), 'amount' => $reward->amount, 'back' => $reward->back, 'left' => $reward->left(), 'status' => $reward->status, 'label' => Reward::STATES[$reward->status], 'readyOn' => $reward->ready_on?->toIso8601String(), 'paidAt' => $reward->source->paid_at->toIso8601String(), 'signs' => array_map(fn (string $flag): string => Checks::SIGNS[$flag][0] ?? $flag, $reward->flags)];
    }
}
