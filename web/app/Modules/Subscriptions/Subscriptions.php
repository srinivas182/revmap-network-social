<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Models\User;
use App\Modules\Billing\Contracts\Dues;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Subscriptions\Contracts\Subscribers;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Free days first, then by the month or by the year, from the same card until the person stops it. */
final readonly class Subscriptions implements Subscribers
{
    public function __construct(private Features $features, private Settings $settings, private Till $till, private Dues $dues, private Notifier $notifier, private AgencyDirectory $agencies) {}

    public function isOn(): bool
    {
        return $this->features->enabled('module.subscriptions');
    }

    public function plan(Role $role): ?Plan
    {
        return Plan::query()->where('is_on', true)->whereJsonContains('roles', $role->value)->orderBy('position')->orderBy('id')->first();
    }

    /** The free days begin when SRE approved the role and the person comes in. */
    public function of(User $user, ?RoleContext $role): ?Subscription
    {
        if (! $this->isOn() || $role === null || ! $role->approved || $this->isCovered($role) || ($plan = $this->plan($role->role)) === null) {
            return null;
        }

        $one = Subscription::query()->createOrFirst(['user_id' => $user->id, 'plan_id' => $plan->id], ['agency_id' => $role->role === Role::Agency ? $role->agencyId : null, 'trial_until' => Subscription::today()->addDays($plan->trial_days), 'status' => $plan->trial_days > 0 ? 'trial' : 'over']);

        return $one->setRelation('plan', $plan);
    }

    /** The agency pays for everyone in it, except for an agent who pays with their own money. */
    public function isCovered(RoleContext $role): bool
    {
        return $role->agencyId !== null && $role->role !== Role::Agency && ! $role->paysOwn && $this->plan(Role::Agency) !== null;
    }

    public function mayPublish(int $userId, ?int $agencyId): bool
    {
        // Nobody is held back while SRE cannot take a payment.
        if (! $this->isOn() || $this->settings->get('subscriptions.needed') === false || ! $this->till->isOpen()) {
            return true;
        }

        $found = Subscription::query()->where(fn ($any) => $any->where('user_id', $userId)->when($agencyId !== null, fn ($query) => $query->orWhere('agency_id', $agencyId)))->get();

        // One who has not opened the page yet has all free days before them.
        return $found->isEmpty() || $found->contains(fn (Subscription $one): bool => $one->status !== 'over');
    }

    /** The agency pays for its agents, so its subscription counts for them. */
    public function isLocked(User $user, RoleContext $role): bool
    {
        // The free days run from the first day at work, also for somebody who never opens the page of the subscription.
        if ($role->approved && ! $this->isCovered($role) && ! Subscription::query()->where('user_id', $user->id)->exists()) {
            $this->of($user, $role);
        }

        return $role->approved && $this->settings->get('subscriptions.locks') !== false && $this->plan($this->isCovered($role) ? Role::Agency : $role->role) !== null && ! $this->mayPublish($this->isCovered($role) ? 0 : $user->id, $role->agencyId);
    }

    public function start(Subscription $one, User $user, string $cycle): string
    {
        if ($one->status === 'active' && $one->cycle === 'year' && $cycle === 'month' && $one->until()->gt(Subscription::today())) {
            throw ValidationException::withMessages(['cycle' => 'Your year is paid already. Choose “Change to monthly after this year”, and nothing is lost.']);
        }

        if ($one->renews() && $one->cycle === $cycle) {
            throw ValidationException::withMessages(['cycle' => "It is paid until {$one->until()->format('j F Y')}, and goes on by itself. You need not pay again."]);
        }

        $isMore = $cycle === 'year' && $one->mayGoYearly();
        $cents = $isMore ? $one->yearly()['pay'] : $one->price($cycle);
        // Nothing changes until it is paid. Someone who closes the payment page keeps what they have.
        $one->update(['wants' => $cycle, 'wants_cents' => $cents]);
        $name = $one->agency_id === null ? $user->name : ($this->agencies->names([$one->agency_id])[$one->agency_id] ?? $user->name);

        return $this->dues->page($user, $one->agency_id, $name, $this->words($one, $cycle).($isMore ? ', less the days of the month that are paid' : ''), $cents, $one->id, '/subscription');
    }

    /** Paid: the new month or year begins after the days that are free or paid already, so nobody loses a day. */
    public function paid(int $id, int $cents = 0): void
    {
        DB::transaction(function () use ($id, $cents): void {
            $one = Subscription::query()->with('plan')->lockForUpdate()->find($id);

            if ($one === null) {
                return;
            }

            $cycle = $one->wants !== null && $cents === $one->wants_cents ? $one->wants : $one->cycle;
            $isMore = $cycle === 'year' && $one->cycle === 'month' && $one->mayGoYearly() && $cents < $one->price('year');
            $from = $isMore ? $one->yearly()['from'] : ($one->until()->gt(Subscription::today()) ? $one->until() : Subscription::today());
            $one->update(['cycle' => $cycle, 'stops' => false, 'wants' => null, 'wants_cents' => null, 'next_cycle' => null, 'status' => 'active', 'started_on' => $one->started_on ?? Subscription::today(), 'paid_until' => $cycle === 'year' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow(), 'told_days' => null, 'tried_on' => null]);
        });
    }

    /** The card said no. The person has some days to put it right. */
    public function failed(int $id): void
    {
        $one = Subscription::query()->with(['user', 'plan'])->find($id);

        if ($one !== null && $one->status !== 'over' && $one->tried_on !== null) {
            $one->update(['status' => 'late']);
            $days = (int) $this->settings->get('subscriptions.grace');
            $this->tell($one, "late.{$one->tried_on->toDateString()}", 'Your card did not work', "Please pay your subscription within {$days} days. Until then everything works as before.");
        }
    }

    /** Once a day. */
    public function look(): int
    {
        if (! $this->isOn()) {
            return 0;
        }

        $today = Subscription::today();
        $grace = (int) $this->settings->get('subscriptions.grace');
        $count = 0;

        foreach (Subscription::query()->with(['plan', 'user'])->whereIn('status', ['trial', 'active', 'late'])->whereRaw('greatest(trial_until, coalesce(paid_until, trial_until)) <= ?', [$today->addDays(14)->toDateString()])->orderBy('id')->lazyById(200) as $one) {
            try {
                $this->follow($one, (int) $today->diffInDays($one->until()), $grace);
                $count++;
            } catch (Throwable $problem) {
                report($problem);
            }
        }

        return $count;
    }

    private function follow(Subscription $one, int $left, int $grace): void
    {
        $day = $one->until()->format('l j F');

        if ($one->status === 'trial') {
            if ($left < 0) {
                $one->update(['status' => 'over']);
                $this->tell($one, 'trial-over', 'Your free days are over', 'Your homes stay on the site. To publish a new home, choose monthly or yearly.');
            } elseif ($left <= 7 && ($one->told_days === null || $one->told_days > ($left <= 1 ? 1 : 7))) {
                $one->update(['told_days' => $left <= 1 ? 1 : 7]);
                $this->tell($one, 'trial-'.($left <= 1 ? 1 : 7), "Your free days end on {$day}", 'Choose monthly or yearly now. You keep the free days that are left.');
            }

            return;
        }

        if ($one->stops) {
            $left < 0 && $one->update(['status' => 'over']) && $this->tell($one, "stopped.{$one->paid_until?->toDateString()}", 'Your subscription has ended', 'You stopped it. Your homes stay on the site, and you can start again any day.');

            return;
        }

        $next = $one->next_cycle ?? $one->cycle;

        if ($one->cycle === 'year' && $left <= 14 && $left > 1 && $one->told_days === null) {
            $one->update(['told_days' => 14]);
            $this->tell($one, "year.{$one->paid_until?->toDateString()}", "Your subscription goes on on {$day}", 'We take '.self::money($one->price($next)).($next === 'month' ? ' for the first month' : '').' from the same card. You can stop it before that day.');
        }

        // Three tries: on the last day, and twice in the days after it.
        if ($left <= 0 && $left >= -$grace && ($one->tried_on === null || $one->tried_on->diffInDays(Subscription::today()) >= 3)) {
            $one->update(['tried_on' => Subscription::today(), 'cycle' => $next, 'next_cycle' => null, 'wants' => null, 'wants_cents' => null]);
            $this->dues->again($this->words($one), $one->price($one->cycle), $one->id) || $this->failed($one->id);
        } elseif ($left < -$grace) {
            $one->update(['status' => 'over']);
            $this->tell($one, "over.{$one->paid_until?->toDateString()}", 'Your subscription is not paid', 'Your homes stay on the site. To publish a new home, please pay on the page.');
        }
    }

    private function words(Subscription $one, ?string $cycle = null): string
    {
        return "SRE subscription {$one->plan->name}, ".(($cycle ?? $one->cycle) === 'year' ? 'one year' : 'one month');
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    private function tell(Subscription $one, string $key, string $title, string $words): void
    {
        $this->notifier->tell($one->user, new Alert(AlertKind::Work, "subscription.{$one->id}.{$key}", $title, $words, '/subscription', new Letter($title, $title, $one->user->firstName(), [$words], button: 'My subscription', link: url('/subscription'), key: 'subscriptions.news')));
    }
}
