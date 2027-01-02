<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Platform\Roles\CurrentRole;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** What an agent or agency pays, until when, and how to stop. */
final readonly class SubscriptionController
{
    public function __construct(private Subscriptions $subscriptions, private CurrentRole $current) {}

    public function show(#[CurrentUser] User $user, Till $till, Settings $settings): Response
    {
        $role = $this->current->get();
        $one = $this->subscriptions->of($user, $role);
        $today = Subscription::today();

        return Inertia::render('subscriptions/mine', [
            'isOpen' => $till->isOpen($user), 'isLocked' => $role !== null && $this->subscriptions->isLocked($user, $role), 'isCovered' => $role !== null && $this->subscriptions->isCovered($role), 'agency' => $role?->agencyName, 'grace' => (int) $settings->get('subscriptions.grace'),
            'one' => $one === null ? null : [
                'plan' => ['name' => $one->plan->name, 'summary' => $one->plan->summary, 'points' => $one->plan->points], 'status' => $one->status, 'label' => Subscription::STATES[$one->status], 'cycle' => $one->cycle, 'stops' => $one->stops, 'renews' => $one->renews(),
                'until' => $one->until()->toDateString(), 'left' => max(0, (int) $today->diffInDays($one->until())), 'trial' => $one->plan->trial_days, 'month' => $one->price('month'), 'year' => $one->price('year'), 'next' => $one->status === 'active' && ! $one->stops ? $one->price($one->next_cycle ?? $one->cycle, $one->until()) : null, 'nextCycle' => $one->next_cycle, 'more' => $one->mayGoYearly() ? ['pay' => $one->yearly()['pay'], 'credit' => $one->yearly()['credit'], 'from' => $one->yearly()['from']->toDateString()] : null,
                'later' => $one->plan->later_after === null ? null : ['after' => $one->plan->later_after, 'month' => $one->plan->later_monthly ?? $one->plan->monthly, 'year' => $one->plan->later_yearly ?? $one->plan->yearly],
                'payments' => DB::table('subscription_payments')->join('bills', 'bills.id', '=', 'bill_id')->where('subscription_id', $one->id)->latest('paid_at')->limit(24)->get(['bills.id', 'number', 'bills.total', 'subscription_payments.paid_at'])->map(fn (stdClass $row): array => ['id' => (int) $row->id, 'number' => $row->number, 'total' => (int) $row->total, 'at' => $row->paid_at]),
            ],
        ]);
    }

    public function start(#[CurrentUser] User $user, Request $request): AnyResponse
    {
        $cycle = $request->validate(['cycle' => ['required', Rule::in(['month', 'year'])]])['cycle'];

        return Inertia::location($this->subscriptions->start($this->mine($user), $user, $cycle));
    }

    /** It goes on until the last day that is paid. */
    public function stop(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $stops = (bool) $request->validate(['stops' => ['required', 'boolean']])['stops'];
        $one = $this->mine($user);
        abort_unless(in_array($one->status, ['active', 'late'], true), 409);
        $one->update(['stops' => $stops]);

        return back()->with('message', $stops ? "It stops after {$one->until()->format('j F Y')}. Nothing more is taken from your card." : 'It goes on as before.');
    }

    /** From year to month, or back: it changes with the next payment, so no paid day is lost. */
    public function next(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $cycle = $request->validate(['cycle' => ['required', Rule::in(['month', 'year'])]])['cycle'];
        $one = $this->mine($user);
        abort_unless($one->status === 'active' && $one->cycle === 'year', 409);
        $one->update(['next_cycle' => $cycle === 'month' ? 'month' : null, 'stops' => false]);

        return back()->with('message', $cycle === 'month' ? "You pay monthly from {$one->until()->format('j F Y')}. Until then your year goes on." : 'You stay with yearly.');
    }

    private function mine(User $user): Subscription
    {
        return $this->subscriptions->of($user, $this->current->get()) ?? abort(404);
    }
}
