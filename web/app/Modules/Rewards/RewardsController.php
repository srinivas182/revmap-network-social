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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Admin: every reward, who earned it and why. */
final class RewardsController
{
    public function index(Request $request, Receipts $receipts): Response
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
            'rewards' => self::told(array_values($page->items()), $receipts), 'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(), 'rules' => RewardRule::query()->where('status', 'live')->count(),
        ]);
    }

    public function show(OpenTimes $homes, Gifts $gifts, ShareTrail $trail, Receipts $receipts, int $id): Response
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
            'gift' => $isFree ? $this->gift($gifts, (int) $source->subject_id) : null,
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

    /** HQ agrees to the group that the seller chose. SRE never chooses for the seller. */
    public function give(#[CurrentUser] User $user, Request $request, Engine $engine, Gifts $gifts, GroupAccounts $groups, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.required' => 'Write why. The history keeps it.']);
        [$reward, $ask] = $this->free($user, $id, $gifts);
        abort_if($ask->account_id === null || $ask->chosen_at === null, 409, 'The seller has not chosen yet.');
        $name = array_column($gifts->groups($ask->listing_id), 'name', 'account')[$ask->account_id] ?? abort(409, 'This group cannot get money now. Ask the seller for another one.');
        abort_if(in_array($ask->account_id, $groups->managed($user->id), true), 403, 'This is for your group, so another person must decide.');
        $money = $gifts->money($ask->listing_id);
        $gifts->give($ask, $engine, $input['reason'], $user);
        $audit->record('reward.given', "reward:{$reward->id}", after: ['money' => Reward::money($money), 'to' => [$name]], reason: $input['reason']);

        return redirect('/admin/rewards')->with('message', 'Done. '.Reward::money($money)." is in the wallet of {$name}.");
    }

    /** Asks the seller: for the first time with an email that the agent gave, or once more. */
    public function askSeller(#[CurrentUser] User $user, Request $request, Gifts $gifts, int $id): RedirectResponse
    {
        $email = $request->validate(['email' => ['nullable', 'email:rfc,filter', 'max:190']])['email'] ?? null;
        [, $ask] = $this->free($user, $id, $gifts);
        $email === null || $ask->update(['email' => mb_strtolower($email)]);

        if (! $gifts->send($ask, 'hq-'.now()->timestamp)) {
            throw ValidationException::withMessages(['email' => 'We know no seller of this home. Ask the agent for the email.']);
        }

        return back()->with('message', 'Sent to the seller.');
    }

    /** The seller said it on the phone. */
    public function byPhone(#[CurrentUser] User $user, Request $request, Gifts $gifts, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['group' => ['required', 'integer'], 'reason' => ['required', 'string', 'min:10', 'max:300']], ['group.required' => 'Which group did the seller choose?', 'reason.*' => 'Write who you spoke to, and when.']);
        [$reward, $ask] = $this->free($user, $id, $gifts);
        $name = array_column($gifts->groups($ask->listing_id), 'name', 'account')[(int) $input['group']] ?? abort(404);
        $ask->update(['account_id' => (int) $input['group'], 'chosen_at' => now(), 'wish' => null, 'by_phone' => true, 'asked_at' => $ask->asked_at ?? now()]);
        $audit->record('reward.seller-chose', "reward:{$reward->id}", after: ['to' => $name], reason: $input['reason']);

        return back()->with('message', "Saved: the seller chose {$name}.");
    }

    /** @return array{Reward, GiftAsk} */
    private function free(User $user, int $id, Gifts $gifts): array
    {
        $reward = Reward::query()->with('source')->where('status', 'check')->whereNull('user_id')->findOrFail($id);
        abort_unless(in_array('nobody', $reward->flags, true), 404);
        abort_if($reward->source->user_id === $user->id, 403, 'This is about you, so another person must decide.');
        $home = (int) $reward->source->subject_id;

        return [$reward, $gifts->open($home) ?? GiftAsk::query()->create(['listing_id' => $home, 'token' => Str::random(40)])];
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
    private function gift(Gifts $gifts, int $home): array
    {
        $ask = $gifts->open($home);
        $groups = $gifts->groups($home);

        return ['state' => $ask?->state() ?? 'nobody', 'money' => $gifts->money($home), 'groups' => $groups, 'group' => array_column($groups, 'name', 'account')[$ask?->account_id] ?? null, 'wish' => $ask?->wish, 'name' => $ask?->name, 'byPhone' => $ask->by_phone ?? false, 'askedAt' => $ask?->asked_at?->toIso8601String(), 'chosenAt' => $ask?->chosen_at?->toIso8601String()];
    }

    /**
     * Each line says what the money is for: the kind and the level, the percent of which sum, which payment, and the invoice (Hitesh, 2 January 2027).
     *
     * @param  list<Reward>  $rewards
     * @return list<array<string, mixed>>
     */
    private static function told(array $rewards, Receipts $receipts): array
    {
        $sources = collect($rewards)->map(fn (Reward $one): Source => $one->source);
        $numbers = $receipts->numbers(array_values($sources->pluck('bill_id')->unique()->all()));
        $payments = $receipts->payments(array_values($sources->pluck('line_id')->unique()->all()));

        return array_map(function (Reward $one) use ($numbers, $payments): array {
            $full = $one->source->full();

            return [...self::card($one), 'type' => match ($one->who) {
                Who::Sre => 'Part of SRE', Who::Sharer => 'Marketing (SNB)', default => "Introduction, level {$one->who->level()}",
            }, 'of' => $one->who === Who::Sre || $full === 0 ? null : Terms::percent((int) round($one->amount * 10_000 / $full)).' of '.Reward::money($full), 'payment' => implode(', ', array_filter([$payments[$one->source->line_id] ?? null, isset($one->why[1]) && str_starts_with((string) $one->why[1], 'The part for ') ? lcfirst(rtrim(substr((string) $one->why[1], 4), '.')) : null])) ?: null, 'invoice' => $numbers[$one->source->bill_id] ?? null];
        }, $rewards);
    }

    /** @return array<string, mixed> */
    public static function card(Reward $reward): array
    {
        return ['id' => $reward->id, 'who' => $reward->who->label(), 'name' => $reward->user?->name, 'about' => $reward->source->about, 'share' => $reward->who === Who::Sre && $reward->source->withGst() ? 'The rest, after GST' : Terms::percent($reward->share), 'amount' => $reward->amount, 'back' => $reward->back, 'left' => $reward->left(), 'status' => $reward->status, 'label' => Reward::STATES[$reward->status], 'readyOn' => $reward->ready_on?->toIso8601String(), 'paidAt' => $reward->source->paid_at->toIso8601String(), 'signs' => array_map(fn (string $flag): string => Checks::SIGNS[$flag][0] ?? $flag, $reward->flags)];
    }
}
