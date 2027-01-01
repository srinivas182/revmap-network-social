<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\SecondPerson;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: the rules that say who earns what. */
final class RulesController
{
    /** From the business plan of 24 December, and for a listing the split of Wes of 30 December. They are drafts until someone approves them. */
    private const STARTERS = [
        ['Seller side listing bonus: who referred the payer', 'listing', 'fee', null],
        ['Socialiser Network Bonus: everyone who did real marketing', 'listing', 'social', null],
        ['Local adverts: who introduced the business', 'advert', 'whole', ['shares' => Split::ADVERT, 'release' => 'paid', 'days' => 14]],
        ['Everything else: who introduced the customer', RewardRule::ANY, 'whole', ['shares' => Split::ELSE, 'release' => 'paid', 'days' => 14]],
    ];

    public function index(Settings $settings, Features $features): Response
    {
        $rules = RewardRule::query()->orderByRaw("array_position(array['live','draft','ended']::varchar[], status)")->orderByDesc('id')->limit(100)->get();

        return Inertia::render('rewards/rules', [
            'rules' => $rules->map(fn (RewardRule $one): array => [...self::card($one), 'words' => $one->read()->words($one->kind, $one->part), 'earned' => (int) Reward::query()->whereIn('source_id', Source::query()->select('id')->where('rule_id', $one->id))->whereNotNull('user_id')->whereIn('status', ['ready', 'waiting', 'check'])->sum(DB::raw('amount - back'))]),
            'advice' => $settings->get('rewards.advice'), 'isOn' => $features->audience('rewards.on') !== Audience::Off,
        ]);
    }

    public function starters(#[CurrentUser] User $user): RedirectResponse
    {
        abort_if(RewardRule::query()->exists(), 409, 'There are rules already.');

        foreach (self::STARTERS as [$name, $kind, $part, $terms]) {
            $rule = RewardRule::query()->create(['name' => $name, 'kind' => $kind, 'part' => $part, 'terms' => Terms::from($terms ?? Split::terms()[$part] ?? [])->toArray(), 'note' => 'Sample figures from the business plan. Nobody has approved them.', 'made_by' => $user->id]);
            $rule->update(['series' => $rule->id]);
        }

        return back()->with('message', 'Three drafts are ready. Check every figure.');
    }

    public function create(Settings $settings): Response
    {
        return $this->page(new RewardRule(['name' => '', 'kind' => 'listing', 'part' => 'social', 'terms' => Terms::from(['shares' => ['sre' => 10000], 'release' => 'sold'])->toArray()]), $settings, null);
    }

    public function show(#[CurrentUser] User $user, Request $request, Settings $settings, TryOut $try, int $id): Response
    {
        $rule = RewardRule::query()->findOrFail($id);
        $days = $request->integer('days');
        $result = null;

        if (in_array($days, [30, 90, 365], true)) {
            $result = [...$try->run($rule, $days), 'days' => $days];
            // Only the version as it is now has been tried.
            $rule->status === 'draft' && $rule->tried_at === null && RewardRule::query()->whereKey($id)->toBase()->update(['tried_at' => now()]);
            $rule->refresh();
        }

        return $this->page($rule, $settings, $result);
    }

    public function example(Request $request, TryOut $try, Settings $settings): JsonResponse
    {
        $rule = $this->fill(new RewardRule, $request);
        $paid = (int) $request->validate(['paid' => ['required', 'integer', 'min:1', 'max:1000000']])['paid'];

        return response()->json($try->example($rule, $paid * 100, (bool) $settings->get('billing.gst')));
    }

    public function store(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        $rule = $this->fill(new RewardRule(['made_by' => $user->id]), $request);
        $rule->save();
        $rule->update(['series' => $rule->id]);
        $audit->record('reward.rule-saved', "reward-rule:{$rule->id}", after: ['name' => $rule->name, 'terms' => $rule->terms]);

        return redirect("/admin/rewards/rules/{$rule->id}")->with('message', 'Saved as a draft. Now try it on past payments.');
    }

    public function update(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $rule = RewardRule::query()->findOrFail($id);

        if ($rule->status !== 'draft') {
            // A live rule is never changed. What was earned with it stays as it was.
            $draft = RewardRule::query()->where(['series' => $rule->series, 'status' => 'draft'])->first() ?? new RewardRule(['series' => $rule->series, 'version' => 1 + (int) RewardRule::query()->where('series', $rule->series)->max('version'), 'made_by' => $user->id]);
            $rule = $draft;
        }

        $before = $rule->terms ?? null;
        $this->fill($rule, $request)->fill(['tried_at' => null, 'note' => null])->save();
        $audit->record('reward.rule-saved', "reward-rule:{$rule->id}", before: ['terms' => $before], after: ['name' => $rule->name, 'terms' => $rule->terms]);

        return redirect("/admin/rewards/rules/{$rule->id}")->with('message', $rule->version > 1 ? "Version {$rule->version} is saved as a draft. The live version goes on until you replace it." : 'Saved.');
    }

    public function live(#[CurrentUser] User $user, Request $request, GoLive $live, SecondPerson $second, int $id): RedirectResponse
    {
        $rule = RewardRule::query()->findOrFail($id);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason'];
        $problem = $live->problem($rule);
        $problem === null || throw ValidationException::withMessages(['reason' => $problem]);
        $data = ['rule' => $rule->id, 'at' => $rule->updated_at->getTimestamp(), 'reason' => $reason];

        if ($second->isNeeded($user, StaffArea::Money)) {
            $second->ask($user, StaffArea::Money, 'reward.live', $data, "Start the reward rule “{$rule->name}”", implode("\n", $rule->read()->words($rule->kind, $rule->part)), $reason);

            return back()->with('message', 'Another person must agree. It is in their list.');
        }

        return back()->with('message', $live->apply($data, $user));
    }

    public function stop(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason'];
        $rule = RewardRule::query()->where('status', 'live')->findOrFail($id);
        $rule->update(['status' => 'ended', 'ended_at' => now()]);
        $audit->record('reward.rule-stopped', "reward-rule:{$id}", after: ['name' => $rule->name], reason: $reason);

        return back()->with('message', 'Stopped. What people earned before stays theirs.');
    }

    public function destroy(int $id): RedirectResponse
    {
        RewardRule::query()->where('status', 'draft')->whereKey($id)->delete();

        return redirect('/admin/rewards/rules')->with('message', 'The draft is gone.');
    }

    /** @return array<string, mixed> */
    private static function card(RewardRule $rule): array
    {
        return ['id' => $rule->id, 'name' => $rule->name, 'version' => $rule->version, 'kind' => $rule->kind, 'part' => $rule->part, 'status' => $rule->status, 'note' => $rule->note, 'triedAt' => $rule->tried_at?->toIso8601String(), 'liveAt' => $rule->live_at?->toIso8601String(), 'endedAt' => $rule->ended_at?->toIso8601String()];
    }

    /** @param array<string, mixed>|null $result */
    private function page(RewardRule $rule, Settings $settings, ?array $result): Response
    {
        $terms = $rule->read();

        return Inertia::render('rewards/rule', [
            'rule' => $rule->exists ? self::card($rule) : null, 'result' => $result, 'problem' => $rule->exists && $rule->status === 'draft' ? app(GoLive::class)->problem($rule) : null, 'social' => (int) $settings->get('rewards.social'), 'gst' => (bool) $settings->get('billing.gst'), 'withGst' => (bool) $settings->get('rewards.with-gst'),
            'form' => ['name' => $rule->name, 'kind' => $rule->kind, 'part' => $rule->part, ...$terms->toArray(), 'over' => intdiv($terms->over, 100), 'raise' => $terms->raise === null ? null : $terms->raise / 100, 'shares' => (object) array_map(fn (int $share): float => $share / 100, $terms->shares)],
            'who' => array_map(fn (Who $one): array => ['key' => $one->value, 'label' => $one->label()], Who::cases()), 'releases' => Terms::RELEASES, 'states' => Terms::STATES,
            'versions' => $rule->series === null ? [] : RewardRule::query()->where('series', $rule->series)->orderByDesc('version')->get()->map(self::card(...)),
        ]);
    }

    private function fill(RewardRule $rule, Request $request): RewardRule
    {
        $read = Terms::read($request->all());

        return $rule->fill(['name' => $read['name'], 'kind' => $read['kind'], 'part' => $read['part'], 'terms' => $read['terms']->toArray()]);
    }
}
