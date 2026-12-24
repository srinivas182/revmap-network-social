<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** The later parts of a home's fee: when each is due, and what happens when the home is sold or taken off. */
final class Fees
{
    public function start(BillLine $line, Bill $bill): void
    {
        $rule = Rule::from($line->rule);
        $rest = (int) $line->full_amount - $line->amount;

        if ($rule->pays === Pays::Once || $rest <= 0 || $line->product_id === null || $line->subject_id === null) {
            return;
        }

        $plan = FeePlan::query()->create(['payer_id' => $bill->payer_id, 'product_id' => $line->product_id, 'listing_id' => $line->subject_id, 'bill_line_id' => $line->id, 'words' => mb_substr(Str::before($line->words, ' (first'), 0, 160), 'total' => $line->full_amount, 'rule' => $line->rule, 'started_on' => Product::today()]);
        $this->spread($plan, $rule, Product::today(), $rest, $rule->days);
    }

    /** Sold, let or taken off the market. */
    public function end(int $listingId, bool $isDone): void
    {
        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->lockForUpdate()->get() as $plan) {
            $rule = Rule::from($plan->rule);
            $today = Product::today();

            foreach ($plan->parts()->where('status', 'waiting')->get() as $part) {
                if (! $isDone && ! $rule->endsFree || $isDone && $rule->pays === Pays::Staged) {
                    $part->update(['due_on' => $part->due_on->min($today)]);
                } elseif ($rule->pays === Pays::Staged || $part->from_on?->gt($today)) {
                    $part->update(['status' => 'dropped']);
                } elseif ($part->to_on?->gt($today)) {
                    // Only the days it was used, today included.
                    $all = self::days($part->from_on ?? $today, $part->to_on);
                    $part->update(['amount' => (int) round($part->amount * self::days($part->from_on ?? $today, $today) / $all), 'to_on' => $today, 'due_on' => $today]);
                }
            }

            $plan->update(['status' => $isDone ? 'done' : 'stopped']);
        }
    }

    /** Back on the market: it goes on where it stopped, with no new first payment. */
    public function resume(int $listingId): void
    {
        $plan = FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'stopped'])->latest('id')->lockForUpdate()->first();

        if ($plan === null || FeePlan::query()->where('listing_id', $listingId)->where('id', '>', $plan->id)->exists()) {
            return;
        }

        $rule = Rule::from($plan->rule);
        $kept = $plan->parts()->where('status', '<>', 'dropped')->get();
        $rest = $plan->total - (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount') - (int) $kept->sum('amount');
        $plan->update(['status' => 'running']);

        if ($rest <= 0) {
            return;
        }

        $last = $kept->max('to_on');
        $from = $last instanceof CarbonImmutable && $last->gte(Product::today()) ? $last->addDay() : Product::today();
        $used = (int) $kept->sum(fn (FeePart $part): int => $part->from_on === null || $part->to_on === null ? 0 : self::days($part->from_on, $part->to_on));
        $this->spread($plan, $rule, $from, $rest, max(1, $rule->days - $used));
    }

    /** A higher price can mean a higher fee. The difference joins the last part. A lower price changes nothing. */
    public function priced(int $listingId, int $value): void
    {
        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->lockForUpdate()->get() as $plan) {
            $price = Price::query()->where('product_id', $plan->product_id)->where('starts_on', '<=', $plan->started_on)->orderByDesc('starts_on')->orderByDesc('id')->first();
            $full = $price?->forHome($value);
            $more = $full === null ? 0 : $full - (int) ($plan->rule['list'] ?? $plan->total);

            if ($more <= 0) {
                continue;
            }

            $plan->update(['total' => $plan->total + $more, 'rule' => [...$plan->rule, 'list' => $full]]);
            $part = $plan->parts()->where('status', 'waiting')->reorder()->orderByDesc('due_on')->first();
            $part === null ? $plan->parts()->create(['due_on' => Product::today(), 'amount' => $more]) : $part->update(['amount' => $part->amount + $more]);
        }
    }

    /** By the day means one invoice at the end of each month, and one at the end. */
    private function spread(FeePlan $plan, Rule $rule, CarbonImmutable $from, int $rest, int $days): void
    {
        if ($rule->pays === Pays::Staged) {
            $plan->parts()->create(['due_on' => $from->addDays($days), 'amount' => $rest]);

            return;
        }

        $end = $from->addDays($days - 1);
        $done = $charged = 0;

        while ($from->lte($end)) {
            $to = $from->endOfMonth()->startOfDay()->min($end);
            $done += self::days($from, $to);
            $amount = (int) round($rest * $done / $days) - $charged;
            $charged += $amount;
            // The day after, when every day in it is over.
            $plan->parts()->create(['from_on' => $from, 'to_on' => $to, 'due_on' => $to->addDay(), 'amount' => $amount]);
            $from = $to->addDay();
        }
    }

    private static function days(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $from->diffInDays($to) + 1;
    }
}
