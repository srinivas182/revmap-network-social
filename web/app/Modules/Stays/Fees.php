<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Billing\Contracts\Dues;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A fixed fee for each home and month, with or without guests (Wes and Srini, 1 January 2027).
 * The first month is free. Not paid: two reminders, then the home is hidden, and back at once when it is paid.
 * A home that is paused costs nothing, and keeps the days that were paid. A better place lasts one month.
 */
final readonly class Fees
{
    public function __construct(private Features $features, private Settings $settings, private Till $till, private Dues $dues, private Notifier $notifier) {}

    /** Nobody is asked, and nobody is hidden, while SRE cannot take a payment. */
    public function isOn(): bool
    {
        return $this->features->enabled('stays.fee') && $this->till->isOpen();
    }

    /** @return int cents for one month of one home. The more homes, the less for each. */
    public function month(int $userId): int
    {
        $homes = Stay::query()->where('user_id', $userId)->whereIn('status', ['live', 'unpaid'])->count();

        return 100 * (int) $this->settings->get(match (true) {
            $homes >= 6 => 'stays.fee-six', $homes >= 2 => 'stays.fee-two', default => 'stays.fee-one',
        });
    }

    public function year(int $userId): int
    {
        return $this->month($userId) * (int) $this->settings->get('stays.year-months');
    }

    /** What a featured place costs on top of the month, so together it is as many times the fee as HQ has set. */
    public function feature(int $userId): int
    {
        return $this->month($userId) * max(1, (int) $this->settings->get('stays.feature-times') - 1);
    }

    /** A home goes on the site, for the first time or again. Gives false when it must be paid first. */
    public function begin(Stay $stay): bool
    {
        $plan = Plan::query()->where('stay_id', $stay->id)->first();
        $today = Nights::today();

        if ($plan === null) {
            // The address counts and not the listing, so a home that is added again has no second free month.
            $isFirst = DB::table('stay_free_months')->insertOrIgnore(['home' => hash('sha256', Str::lower(Str::squish($stay->address()))), 'created_at' => now()]) === 1;
            $plan = Plan::query()->create(['stay_id' => $stay->id, 'status' => 'free', 'until' => $isFirst || ! $this->isOn() ? $today->addMonthNoOverflow() : $today]);
        } elseif (in_array($plan->status, ['paused', 'over'], true)) {
            $plan->update(['status' => $plan->card_of === null ? 'free' : 'active', 'until' => $today->addDays($plan->kept), 'kept' => 0, 'stops' => false, 'tried_on' => null, 'told' => null]);
        }

        if ($this->isOn() && $plan->until->lessThanOrEqualTo($today)) {
            $plan->update(['status' => 'unpaid']);
            $stay->update(['status' => 'unpaid']);

            return false;
        }

        $stay->status === 'live' || $stay->update(['status' => 'live']);

        return true;
    }

    /** The owner takes the home off for a while. It costs nothing, and a better place ends. */
    public function pause(Stay $stay): void
    {
        DB::transaction(function () use ($stay): void {
            $plan = Plan::query()->where('stay_id', $stay->id)->lockForUpdate()->first();
            $plan?->update(['status' => 'paused', 'kept' => max(0, (int) Nights::today()->diffInDays($plan->until))]);
            $stay->update(['status' => 'off', 'featured_until' => null, 'boosted_until' => null, 'boost' => 0]);
        });
    }

    /**
     * Makes the order and gives the address of the page to pay.
     *
     * @param  'month'|'year'|'boost'|'feature'  $what
     * @param  int  $add  whole dollars, for a boost
     */
    public function pay(User $user, Stay $stay, string $what, int $add = 0): string
    {
        if (! $this->isOn()) {
            throw ValidationException::withMessages(['what' => 'Paying is not open yet. Your home stays on the site.']);
        }

        if (! in_array($stay->status, in_array($what, ['month', 'year'], true) ? ['live', 'unpaid'] : ['live'], true)) {
            throw ValidationException::withMessages(['what' => $stay->status === 'unpaid' ? 'Pay the month first. Then you can lift your home.' : 'Your home must be on the site first.']);
        }

        $cents = match ($what) {
            'month' => $this->month($user->id), 'year' => $this->year($user->id), 'feature' => $this->feature($user->id), 'boost' => $add * 100,
        };
        $order = Order::query()->create(['stay_id' => $stay->id, 'user_id' => $user->id, 'what' => $what, 'cents' => $cents]);

        return $this->dues->page($user, null, $user->name, $this->words($stay, $what), $cents, $order->id, '/host/fees', 'stay');
    }

    /** The money came in. A second message about the same payment changes nothing. */
    public function paid(int $orderId): void
    {
        DB::transaction(function () use ($orderId): void {
            $order = Order::query()->whereKey($orderId)->where('status', '<>', 'paid')->lockForUpdate()->first();
            $stay = $order === null ? null : Stay::query()->lockForUpdate()->find($order->stay_id);
            $order?->update(['status' => 'paid', 'paid_at' => now()]);

            if ($order === null || $stay === null) {
                return;
            }

            $today = Nights::today();
            $ends = match ($order->what) {
                'boost' => $this->lift($stay, intdiv($order->cents, 100), $today),
                'feature' => $this->highlight($stay, $today),
                default => $this->renew($stay, $order, $today),
            };
            $order->update(['ends' => $ends]);
        });
    }

    /** The card said no, or the page was closed. */
    public function dropped(int $orderId): void
    {
        $order = Order::query()->where('status', 'open')->find($orderId);
        $order?->update(['status' => 'dropped']);
        $plan = $order === null ? null : Plan::query()->with('stay.user')->where('stay_id', $order->stay_id)->first();

        if ($order !== null && $plan !== null && $plan->status === 'active' && $plan->tried_on !== null && in_array($order->what, ['month', 'year'], true)) {
            $this->late($plan);
        }
    }

    /** Once a day: takes the next month, reminds, hides, and ends a better place. */
    public function look(): int
    {
        $this->places();

        if (! $this->isOn()) {
            return 0;
        }

        $count = 0;

        foreach (Plan::query()->with('stay.user')->whereIn('status', ['free', 'active', 'late'])->where('until', '<=', Nights::today()->addDays(14)->toDateString())->whereHas('stay', fn ($stay) => $stay->where('status', 'live'))->orderBy('id')->lazyById(200) as $plan) {
            try {
                $this->follow($plan, (int) Nights::today()->diffInDays($plan->until));
                $count++;
            } catch (Throwable $problem) {
                report($problem);
            }
        }

        return $count;
    }

    private function follow(Plan $plan, int $left): void
    {
        $stay = $plan->stay;
        $name = $stay->name();
        $hide = (int) $this->settings->get('stays.hide-days');

        if ($plan->stops && $left <= 0) {
            $plan->update(['status' => 'over', 'kept' => 0]);
            $stay->update(['status' => 'off', 'featured_until' => null, 'boosted_until' => null, 'boost' => 0]);
            $this->tell($stay, 'over', "{$name} is off the site", ['You stopped it, and the paid days are over. You can bring it back any day.']);
        } elseif ($plan->status === 'free') {
            $step = $left <= 1 ? 1 : 7;

            if ($left < 1 && $plan->told === null) {
                // Paying was not open until now. Nobody is hidden without a week to read about it.
                $plan->update(['until' => Nights::today()->addDays(7), 'told' => 7]);
                $this->tell($stay, 'free.7', 'Your free time ends in a week', ["{$name} stays on the site for ".self::money($this->month($stay->user_id)).' a month.', 'You pay no part of a booking.']);
            } elseif ($left < 1) {
                $this->late($plan);
            } elseif ($left <= 7 && ! $plan->stops && ($plan->told === null || $plan->told > $step)) {
                $plan->update(['told' => $step]);
                $this->tell($stay, "free.{$step}", 'Your free month ends on '.$plan->until->format('l j F'), ["To keep {$name} on the site, pay ".self::money($this->month($stay->user_id)).' a month, or for a year.', 'You keep the free days that are left. You pay no part of a booking.']);
            }
        } elseif ($plan->status === 'active') {
            if ($plan->cycle === 'year' && $left > 1 && $plan->told === null && ! $plan->stops) {
                $plan->update(['told' => 14]);
                $this->tell($stay, 'year', "{$name} goes on on ".$plan->until->format('l j F'), ['We take '.self::money($this->year($stay->user_id)).' from the same card for one more year. You can stop it before that day.']);
            } elseif ($left <= 0 && ($plan->tried_on === null || $plan->tried_on->lessThan($plan->until))) {
                $this->charge($plan);
            } elseif ($left <= 0 && $left <= -$hide) {
                // The bank has not answered for days. Then it is not paid.
                $this->late($plan);
            }
        } elseif ($left <= -$hide) {
            $plan->update(['status' => 'unpaid']);
            $stay->update(['status' => 'unpaid']);
            $this->tell($stay, 'hidden', "{$name} is hidden", ['It is not paid, so guests do not see it now. Nothing is lost.', 'Pay, and it is back at once.']);
        } elseif ($left < 0) {
            $this->tell($stay, 'again', "Please pay for {$name}", ['We did not get the fee yet. Tomorrow guests do not see it any more.']);
        }
    }

    private function charge(Plan $plan): void
    {
        $stay = $plan->stay;
        $cents = $plan->cycle === 'year' ? $this->year($stay->user_id) : $this->month($stay->user_id);
        $plan->update(['tried_on' => Nights::today()]);
        $order = Order::query()->create(['stay_id' => $stay->id, 'user_id' => $stay->user_id, 'what' => $plan->cycle, 'cents' => $cents]);

        if (! $this->dues->again($this->words($stay, $plan->cycle), $cents, $order->id, 'stay', $plan->card_of)) {
            $this->dropped($order->id);
        }
    }

    private function late(Plan $plan): void
    {
        $plan->update(['status' => 'late']);
        $name = $plan->stay->name();
        $this->tell($plan->stay, 'late', "Please pay for {$name}", [$plan->card_of === null ? 'Your free month is over.' : 'Your card did not work.', 'It stays on the site for '.(int) $this->settings->get('stays.hide-days').' more days. After that guests do not see it until it is paid.']);
    }

    private function renew(Stay $stay, Order $order, CarbonImmutable $today): CarbonImmutable
    {
        $plan = Plan::query()->where('stay_id', $stay->id)->lockForUpdate()->firstOrFail();
        // Free or paid days that are left are added, so nobody loses a day.
        $from = $plan->until->max($today);
        $until = $order->what === 'year' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
        $isPaused = in_array($plan->status, ['paused', 'over'], true);
        $plan->update(['cycle' => $order->what, 'until' => $until, 'card_of' => $order->id, 'stops' => false, 'tried_on' => null, 'told' => null, ...($isPaused ? ['kept' => $plan->kept + (int) $from->diffInDays($until)] : ['status' => 'active'])]);
        $stay->status === 'unpaid' && $stay->update(['status' => 'live']);

        return $until;
    }

    /** More money on a boost that runs lifts the home higher until the same day. */
    private function lift(Stay $stay, int $dollars, CarbonImmutable $today): CarbonImmutable
    {
        $runs = $stay->boosted_until !== null && $stay->boosted_until->greaterThan($today);
        $ends = $runs ? $stay->boosted_until : $today->addMonthNoOverflow();
        $stay->update(['boost' => ($runs ? $stay->boost : 0) + $dollars, 'boosted_until' => $ends]);

        return $ends;
    }

    private function highlight(Stay $stay, CarbonImmutable $today): CarbonImmutable
    {
        $ends = ($stay->featured_until === null ? $today : $stay->featured_until->max($today))->addMonthNoOverflow();
        $stay->update(['featured_until' => $ends]);

        return $ends;
    }

    /** A better place ends by itself after its month. The owner hears it three days before, and on the day. */
    private function places(): void
    {
        $today = Nights::today();

        foreach (['featured_until' => 'featured place', 'boosted_until' => 'boost'] as $field => $word) {
            foreach (Stay::query()->with('user')->where('status', 'live')->whereIn($field, [$today->toDateString(), $today->addDays(3)->toDateString()])->lazyById(200) as $stay) {
                $isOver = ($field === 'boosted_until' ? $stay->boosted_until : $stay->featured_until)?->equalTo($today) === true;
                $this->tell($stay, "{$field}.".($isOver ? 'over' : 'soon'), $isOver ? "The {$word} of {$stay->name()} is over" : "The {$word} of {$stay->name()} ends in 3 days", ['It is on the site as a standard home'.($isOver ? ' now.' : ' after that.'), 'Nothing is paid by itself. Do it again if it helped you.']);
            }

            Stay::query()->whereNotNull($field)->where($field, '<=', $today->toDateString())->update([$field => null, ...($field === 'boosted_until' ? ['boost' => 0] : [])]);
        }
    }

    private function words(Stay $stay, string $what): string
    {
        return "SRE Stays, {$stay->name()}: ".Order::WORDS[$what];
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /** @param list<string> $lines */
    private function tell(Stay $stay, string $what, string $title, array $lines): void
    {
        $this->notifier->tell($stay->user, new Alert(AlertKind::Stay, "stay-fee.{$stay->id}.{$what}.".Nights::today()->toDateString(), $title, $lines[0], '/host/fees', new Letter($title, $title, $stay->user->firstName(), $lines, button: 'Open my fees', link: url('/host/fees'), key: 'stays.news')));
    }
}
