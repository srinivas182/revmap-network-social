<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Everything about subscriptions on one page of HQ: prices, free days, shares and who pays. */
final readonly class AdminController
{
    private const ROLES = [Role::Agent, Role::Agency, Role::BuyersAgent, Role::PropertyManager, Role::Advertiser];

    public function __construct(private Audit $audit, private Shares $shares, private Settings $settings) {}

    public function index(Request $request, Subscriptions $subscriptions, Features $features, Till $till): Response
    {
        $find = trim((string) $request->string('find')->limit(80, ''));
        $state = array_key_exists((string) $request->query('state'), Subscription::STATES) ? (string) $request->query('state') : '';
        $like = '%'.addcslashes($find, '%_\\').'%';
        $page = Subscription::query()->with(['user:id,name,email', 'plan'])->when($state !== '', fn ($query) => $query->where('status', $state))
            ->when($find !== '', fn ($query) => $query->whereIn('user_id', User::query()->select('id')->where(fn ($any) => $any->whereLike('name', $like)->orWhereLike('email', $like))))->latest('id')->paginate(20)->withQueryString();
        $counts = Subscription::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        // A year counts as twelve months.
        $running = Subscription::query()->with('plan')->where('status', 'active')->where('stops', false)->get()->sum(fn (Subscription $one): int => $one->cycle === 'year' ? intdiv($one->price('year'), 12) : $one->price('month'));
        $months = DB::table('subscription_payments')->where('paid_at', '>=', now()->subMonthsNoOverflow(5)->startOfMonth())->selectRaw("to_char(paid_at at time zone 'Australia/Melbourne', 'YYYY-MM') as month, sum(divided) as total")->groupBy('month')->pluck('total', 'month');

        return Inertia::render('subscriptions/admin', [
            'on' => $subscriptions->isOn(), 'pays' => $features->enabled('subscriptions.pay'), 'isOpen' => $till->isOpen(), 'gst' => (bool) $this->settings->get('billing.gst'),
            'plans' => Plan::query()->orderBy('position')->orderBy('id')->get(), 'roles' => array_map(fn (Role $one): array => ['key' => $one->value, 'label' => $one->label()], self::ROLES),
            'levels' => array_values($this->shares->levels()), 'rules' => ['needed' => $this->settings->get('subscriptions.needed') !== false, 'grace' => (int) $this->settings->get('subscriptions.grace'), 'wait' => (int) $this->settings->get('subscriptions.wait-days')],
            'counts' => array_map(fn (string $key): int => (int) ($counts[$key] ?? 0), array_combine(array_keys(Subscription::STATES), array_keys(Subscription::STATES))), 'running' => $running, 'states' => Subscription::STATES,
            'months' => array_map(fn (int $ago): array => ['at' => $month = now('Australia/Melbourne')->startOfMonth()->subMonthsNoOverflow($ago)->format('Y-m'), 'total' => (int) ($months[$month] ?? 0)], range(5, 0)),
            'given' => (int) DB::table('subscription_parts')->sum('cents'), 'came' => (int) DB::table('subscription_payments')->sum('divided'),
            'paid' => $this->paid(),
            'find' => $find, 'state' => $state, 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(),
            'people' => array_map(fn (Subscription $one): array => ['id' => $one->id, 'user' => $one->user_id, 'name' => $one->user->name, 'email' => $one->user->email, 'plan' => $one->plan->name, 'status' => $one->status, 'cycle' => $one->cycle, 'stops' => $one->stops, 'until' => $one->until()->toDateString()], $page->items()),
        ]);
    }

    /** @return list<array<string, mixed>> the last payments, and who gets what of each */
    private function paid(): array
    {
        $rows = DB::table('subscription_payments')->join('subscriptions', 'subscriptions.id', '=', 'subscription_id')->join('users', 'users.id', '=', 'subscriptions.user_id')->join('bills', 'bills.id', '=', 'bill_id')
            ->latest('subscription_payments.paid_at')->limit(20)->get(['subscription_payments.id', 'divided', 'subscription_payments.paid_at', 'ready_at', 'users.name', 'bill_id', 'bills.number']);
        $parts = DB::table('subscription_parts')->leftJoin('users', 'users.id', '=', 'user_id')->whereIn('subscription_payment_id', $rows->pluck('id'))->orderBy('level')->get(['subscription_payment_id', 'level', 'share', 'cents', 'users.name', 'user_id'])->groupBy('subscription_payment_id');

        return array_values($rows->map(fn (stdClass $one): array => [
            'id' => (int) $one->id, 'name' => $one->name, 'number' => $one->number, 'bill' => (int) $one->bill_id, 'divided' => (int) $one->divided, 'at' => $one->paid_at, 'readyAt' => $one->ready_at, 'isReady' => now()->gte((string) $one->ready_at),
            'kept' => (int) $one->divided - (int) ($parts[$one->id] ?? collect())->sum('cents'),
            'parts' => array_values(($parts[$one->id] ?? collect())->map(fn (stdClass $part): array => ['level' => (int) $part->level, 'share' => (int) $part->share, 'cents' => (int) $part->cents, 'name' => $part->name, 'user' => $part->user_id])->all()),
        ])->all());
    }

    public function plan(Request $request, ?int $id = null): RedirectResponse
    {
        $money = ['required', 'integer', 'min:100', 'max:10000000'];
        $input = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'summary' => ['nullable', 'string', 'max:200'], 'points' => ['array', 'max:8'], 'points.*' => ['string', 'max:120'], 'roles' => ['required', 'array', 'min:1'], 'roles.*' => [Rule::in(array_column(self::ROLES, 'value'))],
            'monthly' => $money, 'yearly' => $money, 'trial_days' => ['required', 'integer', 'min:0', 'max:365'], 'later_after' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'later_monthly' => ['nullable', 'required_with:later_after', 'integer', 'min:100', 'max:10000000'], 'later_yearly' => ['nullable', 'required_with:later_after', 'integer', 'min:100', 'max:10000000'], 'is_on' => ['required', 'boolean'],
            'split' => ['nullable', 'array:commission,levels'], 'split.commission' => ['required_with:split', 'integer', 'min:0', 'max:'.Shares::WHOLE], 'split.levels' => ['required_with:split', 'array', 'size:'.Shares::LEVELS], 'split.levels.*' => ['required', 'integer', 'min:0', 'max:'.Shares::WHOLE],
        ], ['split.commission.max' => 'At most 100%.', 'roles.required' => 'Choose who needs it.', 'monthly.min' => 'At least $1.', 'yearly.min' => 'At least $1.', 'later_monthly.required_with' => 'Write the later price.', 'later_yearly.required_with' => 'Write the later price.']);
        if (array_sum($input['split']['levels'] ?? []) > Shares::WHOLE) {
            return back()->withErrors(['split.levels' => 'More than 100% cannot be divided.']);
        }

        $others = Plan::query()->where('is_on', true)->when($id !== null, fn ($query) => $query->whereKeyNot($id))->get();

        foreach ($input['is_on'] ? $input['roles'] : [] as $role) {
            if (($other = $others->first(fn (Plan $one): bool => in_array($role, $one->roles, true))) !== null) {
                return back()->withErrors(['roles' => Role::from($role)->label()." is in the plan {$other->name} already."]);
            }
        }

        $plan = $id === null ? new Plan(['position' => 100]) : Plan::query()->findOrFail($id);
        $before = $plan->only(['name', 'monthly', 'yearly', 'trial_days', 'later_after', 'is_on', 'split']);
        $plan->fill([...$input, 'split' => $input['split'] ?? null, 'points' => array_values(array_filter($input['points'] ?? [], filled(...))), 'later_after' => $input['later_after'] ?? null, 'later_monthly' => isset($input['later_after']) ? $input['later_monthly'] : null, 'later_yearly' => isset($input['later_after']) ? $input['later_yearly'] : null])->save();
        $this->audit->record('subscriptions.plan', "plan:{$plan->id}", $before, $plan->only(['name', 'monthly', 'yearly', 'trial_days', 'later_after', 'is_on', 'split']));

        return back()->with('message', 'Saved. New prices count from the next payment.');
    }

    public function levels(Request $request): RedirectResponse
    {
        $input = $request->validate(['levels' => ['required', 'array', 'size:'.Shares::LEVELS], 'levels.*' => ['required', 'integer', 'min:0', 'max:'.Shares::WHOLE]], ['levels.*.required' => 'Write a percentage, or 0.']);

        if (array_sum(array_map(intval(...), $input['levels'])) > Shares::WHOLE) {
            return back()->withErrors(['levels' => 'More than 100% cannot be divided.']);
        }

        $before = $this->shares->levels();
        DB::transaction(function () use ($input): void {
            foreach (array_values($input['levels']) as $at => $share) {
                DB::table('subscription_levels')->where('level', $at + 1)->update(['share' => (int) $share]);
            }
        });
        $this->audit->record('subscriptions.levels', 'subscriptions', ['levels' => $before], ['levels' => $this->shares->levels()]);

        return back()->with('message', 'Saved. It counts for payments from now on.');
    }

    /** A person at SRE gives somebody more free days. */
    public function days(Request $request, int $id): RedirectResponse
    {
        $days = (int) $request->validate(['days' => ['required', 'integer', 'min:1', 'max:365']])['days'];
        $one = Subscription::query()->with('user')->findOrFail($id);
        $from = $one->until()->gt(Subscription::today()) ? $one->until() : Subscription::today();
        $one->update($one->status === 'active' ? ['paid_until' => $from->addDays($days), 'told_days' => null] : ['trial_until' => $from->addDays($days), 'status' => 'trial', 'told_days' => null]);
        $this->audit->record('subscriptions.days', "user:{$one->user_id}", after: ['days' => $days, 'until' => $one->until()->toDateString()]);

        return back()->with('message', "{$one->user->name} has {$days} more days, until {$one->until()->format('j F Y')}.");
    }
}
