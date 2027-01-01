<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\UnusedDays;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Events\EventRecorder;
use Carbon\CarbonImmutable;

/**
 * The day rate of Wes (30 December 2026). All is paid at the start. One part is for the listing, and the other is used day
 * by day, most on the first day. What is not used when the home sells goes back by itself to whoever paid.
 */
final readonly class DayRate implements UnusedDays
{
    public function __construct(private Refunds $refunds, private EventRecorder $events) {}

    public function start(FeePlan $plan): void
    {
        $plan->update(['counts_from' => Product::today()]);
    }

    /** Off the market. These days do not count. */
    public function pause(FeePlan $plan): void
    {
        $plan->update(['used_days' => $this->days($plan), 'counts_from' => null, 'status' => 'stopped', 'stopped_on' => Product::today()]);
    }

    public function resume(FeePlan $plan): void
    {
        $plan->update(['counts_from' => Product::today(), 'status' => 'running', 'stopped_on' => null]);
    }

    /** @param bool $isSold whether the home was sold; otherwise the rule of the package says if unused days go back */
    public function end(FeePlan $plan, bool $isSold): void
    {
        $back = $isSold || Rule::from($plan->rule)->endsFree ? $this->look($plan)['back'] : 0;
        $plan->update(['used_days' => $this->days($plan), 'counts_from' => null, 'status' => $isSold ? 'done' : 'over', 'stopped_on' => Product::today(), 'back' => $back]);
        $back > 0 && $this->giveBack($plan);
        $this->events->record(new PackageClosed($plan->listing_id, $isSold));
    }

    /** Days on the market so far. The day of listing is day 0. */
    public function days(FeePlan $plan, ?CarbonImmutable $at = null): int
    {
        return min(Rule::from($plan->rule)->days, $plan->used_days + ($plan->counts_from === null ? 0 : max(0, (int) $plan->counts_from->diffInDays($at ?? Product::today()))));
    }

    /**
     * How the money of this package stands now, in cents.
     *
     * @return array{paid: int, listing: int, rest: int, used: int, back: int, day: int, days: int, each: list<int>, ends: bool, paused: bool, onBill: bool}
     */
    public function look(FeePlan $plan): array
    {
        $rule = Rule::from($plan->rule);
        $paid = (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount');
        $listing = $rule->open($paid);
        $each = Campaign::days($paid - $listing, $rule->days);
        $day = $this->days($plan);
        $used = $listing + array_sum(array_slice($each, 0, $day));

        return ['paid' => $paid, 'listing' => $listing, 'rest' => $paid - $listing, 'used' => $used, 'back' => $paid - $used, 'day' => $day, 'days' => $rule->days, 'each' => $each, 'ends' => $rule->endsFree, 'paused' => $plan->counts_from === null, 'onBill' => $plan->parts()->where('is_first', true)->where('status', 'waiting')->exists()];
    }

    /** On the invoice that was paid. While it waits for the monthly bill, that bill gets lower. Not paid yet: tomorrow again. */
    public function giveBack(FeePlan $plan): bool
    {
        if ($plan->back < 1 || $plan->back_at !== null) {
            return false;
        }

        $line = BillLine::query()->findOrFail($plan->bill_line_id);
        $part = $plan->parts()->where('is_first', true)->first();
        $words = "{$plan->words}: day {$plan->used_days} of ".Rule::from($plan->rule)->days.'. The unused days go back.';

        if ($part?->status === 'waiting') {
            $part->update(['amount' => max(0, $part->amount - $plan->back)]);
        } else {
            $bill = Bill::query()->whereKey($part->bill_id ?? $line->bill_id)->firstOrFail();
            // On a monthly bill the home stands on its own line.
            $row = $part?->bill_id === null ? $line->id : BillLine::query()->where(['bill_id' => $bill->id, 'subject_id' => $plan->listing_id])->value('id');
            $cents = min($plan->back, max(0, $bill->total - $bill->refunded));

            if ($bill->status !== 'paid' || $bill->intent === null) {
                return false;
            }

            if ($cents > 0) {
                $this->refunds->give($bill, $cents, $words, null, line: $row === null ? null : (int) $row);
            }
        }

        $plan->update(['back_at' => now()]);

        return true;
    }

    /**
     * Packages that count by the day, the newest first.
     *
     * @return list<array{id: int, listing: int, address: string, by: string, seller: bool, day: int, days: int, paid: int, used: int, back: int, paused: bool}>
     */
    public function list(HomesToPublish $homes): array
    {
        $plans = FeePlan::query()->with('payer')->whereIn('status', ['running', 'stopped'])->latest('id')->limit(300)->get()->filter(fn (FeePlan $one): bool => Rule::from($one->rule)->byRate())->take(50);
        $names = $homes->addresses(array_values(array_map(intval(...), $plans->pluck('listing_id')->all())));

        return array_values($plans->map(fn (FeePlan $one): array => ['id' => $one->id, 'listing' => $one->listing_id, 'address' => $names[$one->listing_id] ?? '', 'by' => $one->payer->name, 'seller' => $one->owner_id !== null, ...array_intersect_key($this->look($one), array_flip(['day', 'days', 'paid', 'used', 'back', 'paused']))])->all());
    }

    /** Test server only: as if days have passed, so nobody waits 25 days to see the end. */
    public function ahead(FeePlan $plan, int $days): void
    {
        $plan->update(['used_days' => min(Rule::from($plan->rule)->days, $plan->used_days + $days)]);
        $this->events->record(new ReceiptChanged((int) BillLine::query()->whereKey($plan->bill_line_id)->value('bill_id')));
    }

    /** Money that could not go back yet, because the invoice was not paid. */
    public function again(): int
    {
        return FeePlan::query()->where('back', '>', 0)->whereNull('back_at')->get()->filter(fn (FeePlan $one): bool => (bool) rescue(fn (): bool => $this->giveBack($one)))->count();
    }

    /** @return list<int> */
    public function running(): array
    {
        return array_values(array_map(intval(...), FeePlan::query()->whereNotNull('counts_from')->where('status', 'running')->pluck('listing_id')->all()));
    }

    public function coming(int $listingId): int
    {
        $sum = 0;

        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->get() as $plan) {
            $rule = Rule::from($plan->rule);

            if ($rule->campaign === Campaign::ExtendedSale && ! $rule->endsFree) {
                $part = (int) $plan->parts()->where('is_first', false)->where('status', '<>', 'dropped')->where(fn ($part) => $part->whereNull('bill_id')->orWhereNotIn('bill_id', Bill::query()->select('id')->whereNotNull('paid_at')))->sum('amount');
                // Without the admin fee of a 30 day account, because nobody earns from it.
                $sum += (int) round($part * 100 / (100 + (int) ($plan->rule['fee'] ?? 0)));
            }
        }

        return $sum;
    }

    public function left(int $listingId): ?float
    {
        $plan = FeePlan::query()->where('listing_id', $listingId)->whereIn('status', ['running', 'stopped'])->latest('id')->first();

        if ($plan === null || ! Rule::from($plan->rule)->byRate()) {
            return null;
        }

        $now = $this->look($plan);

        return $now['rest'] === 0 ? 0.0 : $now['back'] / $now['rest'];
    }
}
