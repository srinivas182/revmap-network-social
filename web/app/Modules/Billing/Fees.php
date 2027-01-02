<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Events\EventRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** What is still to pay for a home after its first payment, and what happens when it is sold, taken off, or its price goes up. */
final class Fees
{
    public function __construct(private readonly EventRecorder $events) {}

    public function start(BillLine $line, Bill $bill): void
    {
        if ($line->product_id === null || $line->subject_id === null) {
            return;
        }

        $rule = Rule::from($line->rule);
        $plan = FeePlan::query()->create(['payer_id' => $bill->payer_id, 'product_id' => $line->product_id, 'listing_id' => $line->subject_id, 'bill_line_id' => $line->id, 'words' => mb_substr(Str::before($line->words, ' (first'), 0, 160), 'total' => $line->full_amount ?? $line->amount, 'rule' => $line->rule, 'started_on' => Product::today()]);
        // Asked for here, because Again needs the listings, and they need the till.
        app(Again::class)->bought($plan, $bill);

        if ($rule->byRate()) {
            app(DayRate::class)->start($plan);

            return;
        }

        $rest = $plan->total - $line->amount;

        if ($rest <= 0) {
            return;
        }

        $rule->campaign?->byDay() ? $this->spread($plan, Campaign::days($rest, $rule->days), $plan->started_on) : $plan->parts()->create(['due_on' => $plan->started_on->addDays(Campaign::REST_AFTER), 'amount' => $rest]);
    }

    /**
     * One invoice at the end of each month, not one for every day.
     *
     * @param  list<int>  $each  what each day costs, from the first of these days
     */
    private function spread(FeePlan $plan, array $each, CarbonImmutable $start): void
    {
        $from = $start;
        $end = $from->addDays(count($each) - 1);

        while ($from->lte($end)) {
            $to = $from->endOfMonth()->startOfDay()->min($end);
            $plan->parts()->create(['from_on' => $from, 'to_on' => $to, 'due_on' => $to->addDay(), 'amount' => self::between($each, $start, $from, $to)]);
            $from = $to->addDay();
        }
    }

    /** Back on the market after a free ending: it goes on where it stopped, with no new first payment. */
    public function resume(int $listingId): void
    {
        $plan = FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'stopped'])->latest('id')->lockForUpdate()->first();

        if ($plan === null) {
            return;
        }

        $rule = Rule::from($plan->rule);

        if ($rule->byRate()) {
            app(DayRate::class)->resume($plan);

            return;
        }

        $rest = $plan->total - (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount');
        $used = $plan->parts()->where('status', '<>', 'dropped')->whereNotNull('to_on')->get();
        $plan->update(['status' => 'running']);

        if (! $rule->campaign?->byDay()) {
            // Only the days that were left, so leaving and coming back does not start a new month.
            $dropped = $plan->parts()->where('status', 'dropped')->orderByDesc('id')->first();
            $dropped === null || ($left = min($dropped->amount, self::unbilled($plan, $rest))) <= 0 || $plan->parts()->create(['due_on' => Product::today()->addDays(max(0, (int) ($plan->stopped_on ?? Product::today())->diffInDays($dropped->due_on))), 'amount' => $left]);

            return;
        }

        $left = array_slice(Campaign::days($rest, $rule->days), (int) $used->sum(fn (FeePart $part): int => $part->from_on === null || $part->to_on === null ? 0 : (int) $part->from_on->diffInDays($part->to_on) + 1));
        $last = $used->max('to_on');
        // A day that is already charged is not charged again.
        $left === [] || $this->spread($plan, $left, $last instanceof CarbonImmutable && $last->gte(Product::today()) ? $last->addDay() : Product::today());
    }

    /** Sold early by the day: only the days used. Taken off the market: the rest is due now, unless the package ends free. */
    public function end(int $listingId, bool $isSold, ?string $why = null): void
    {
        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->lockForUpdate()->get() as $plan) {
            $rule = Rule::from($plan->rule);
            $today = Product::today();

            if ($rule->byRate()) {
                $isSold ? app(DayRate::class)->end($plan, true) : app(DayRate::class)->pause($plan);

                continue;
            }

            $byDay = (bool) $rule->campaign?->byDay();
            $stopsEarly = $isSold ? $byDay : $rule->endsFree;

            // The first payment is owed whatever happens next, also when it waits for the monthly bill.
            foreach ($plan->parts()->where('status', 'waiting')->where('is_first', false)->get() as $part) {
                if (! $stopsEarly || ($part->to_on !== null && $part->to_on->lte($today)) || ($byDay && $part->from_on === null)) {
                    $part->update(['due_on' => $part->due_on->min($today), 'why' => $part->due_on->gt($today) ? $why : $part->why]);
                } elseif ($part->from_on === null || $part->to_on === null || $part->from_on->gt($today)) {
                    $part->update(['status' => 'dropped']);
                } else {
                    // Only the days it was used, today included. Each part starts at the day of the plan where the one before it ended.
                    $before = (int) $plan->parts()->where('status', '<>', 'dropped')->where('id', '<', $part->id)->whereNotNull('to_on')->get()->sum(fn (FeePart $one): int => $one->from_on === null || $one->to_on === null ? 0 : (int) $one->from_on->diffInDays($one->to_on) + 1);
                    $rest = $plan->total - (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount');
                    $part->update(['to_on' => $today, 'due_on' => $today, 'amount' => array_sum(array_slice(Campaign::days($rest, $rule->days), $before, (int) $part->from_on->diffInDays($today) + 1))]);
                }
            }

            ($isSold || $rule->endsFree) && $plan->update(['status' => $isSold ? 'done' : 'stopped', 'stopped_on' => $today]);
            $isSold && $this->events->record(new PackageClosed($listingId, true));
        }

        if ($isSold) {
            // Taken off first and sold after: an Extended Sale is paid when the home sells, whoever sold it.
            foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'stopped'])->lockForUpdate()->get() as $plan) {
                if (Rule::from($plan->rule)->byRate()) {
                    app(DayRate::class)->end($plan, true);

                    continue;
                }

                $dropped = Rule::from($plan->rule)->campaign?->byDay() ? null : $plan->parts()->where('status', 'dropped')->orderByDesc('id')->first();
                $rest = $plan->total - (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount');
                $dropped === null || ($left = min($dropped->amount, self::unbilled($plan, $rest))) <= 0 || $plan->parts()->create(['due_on' => Product::today(), 'amount' => $left, 'why' => $why]);
                $plan->update(['status' => 'done']);
            }
        }
    }

    /** Over for good without a sale: the owner stops, the time ran out, or an agent did not bring it back. */
    public function close(FeePlan $plan): void
    {
        if (Rule::from($plan->rule)->byRate()) {
            app(DayRate::class)->end($plan, false);

            return;
        }

        // Sold later without a new package: the rest of an Extended Sale is still owed, as before.
        $plan->update($plan->owner_id === null && $plan->status === 'stopped' ? ['good_until' => null] : ['status' => 'over', 'stopped_on' => Product::today()]);
        $this->events->record(new PackageClosed($plan->listing_id, false));
    }

    /** A higher price can mean a higher fee, and the difference is due at once. A lower price changes nothing. */
    public function priced(int $listingId, int $value): void
    {
        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->lockForUpdate()->get() as $plan) {
            $rule = Rule::from($plan->rule);
            $fee = Price::query()->where('product_id', $plan->product_id)->where('starts_on', '<=', $plan->started_on)->orderByDesc('starts_on')->orderByDesc('id')->first()?->forHome($value, $rule->campaign, $plan->started_on);
            $most = (int) ($plan->rule['most'] ?? $plan->total);
            $full = $fee === null ? 0 : $rule->full($fee);

            if ($full > $most) {
                $plan->update(['rule' => [...$plan->rule, 'most' => $full]]);
                $extra = (int) ($plan->rule['fee'] ?? 0);
                $plan->parts()->create(['due_on' => Product::today(), 'amount' => Checkout::later($full - $most, $extra), 'why' => 'the difference, because the '.($rule->campaign?->isRental() ? 'rent' : 'price').' is now $'.number_format($value).': '.Bill::money($full).' less '.Bill::money($most).($extra === 0 ? '' : ", with {$extra}% admin fee")]);
            }
        }
    }

    /** What of the rest has no invoice and waits for none, so leaving and coming back never charges it twice. */
    private static function unbilled(FeePlan $plan, int $rest): int
    {
        return max(0, $rest - (int) $plan->parts()->where('status', '<>', 'dropped')->where('is_first', false)->where(fn ($part) => $part->whereNull('why')->orWhere('why', 'like', 'the rest%'))->sum('amount'));
    }

    /** @param list<int> $each */
    private static function between(array $each, CarbonImmutable $start, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return array_sum(array_slice($each, (int) $start->diffInDays($from), (int) $from->diffInDays($to) + 1));
    }
}
