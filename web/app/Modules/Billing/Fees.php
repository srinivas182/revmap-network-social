<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** What is still to pay for a home after its first payment, and what happens when it is sold, taken off, or its price goes up. */
final class Fees
{
    public function start(BillLine $line, Bill $bill): void
    {
        if ($line->product_id === null || $line->subject_id === null) {
            return;
        }

        $rule = Rule::from($line->rule);
        $plan = FeePlan::query()->create(['payer_id' => $bill->payer_id, 'product_id' => $line->product_id, 'listing_id' => $line->subject_id, 'bill_line_id' => $line->id, 'words' => mb_substr(Str::before($line->words, ' (first'), 0, 160), 'total' => $line->full_amount ?? $line->amount, 'rule' => $line->rule, 'started_on' => Product::today()]);
        $rest = $plan->total - $line->amount;

        if ($rest <= 0) {
            return;
        }

        if (! $rule->campaign?->byDay()) {
            $plan->parts()->create(['due_on' => $plan->started_on->addDays(Campaign::REST_AFTER), 'amount' => $rest]);

            return;
        }

        // One invoice at the end of each month, not one for every day.
        $each = Campaign::days($rest, $rule->days);
        $from = $plan->started_on;
        $end = $from->addDays($rule->days - 1);

        while ($from->lte($end)) {
            $to = $from->endOfMonth()->startOfDay()->min($end);
            $plan->parts()->create(['from_on' => $from, 'to_on' => $to, 'due_on' => $to->addDay(), 'amount' => self::between($each, $plan->started_on, $from, $to)]);
            $from = $to->addDay();
        }
    }

    /** Sold early by the day: only the days used. Every other ending: the rest is due now. */
    public function end(int $listingId, bool $isSold): void
    {
        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->lockForUpdate()->get() as $plan) {
            $rule = Rule::from($plan->rule);
            $today = Product::today();
            $parts = $plan->parts()->where('status', 'waiting')->get();

            foreach ($parts as $part) {
                if (! $isSold || ! $rule->campaign?->byDay() || $part->from_on === null || $part->to_on === null || $part->to_on->lte($today)) {
                    $part->update(['due_on' => $part->due_on->min($today)]);
                } elseif ($part->from_on->gt($today)) {
                    $part->update(['status' => 'dropped']);
                } else {
                    $rest = $plan->total - (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount');
                    $part->update(['to_on' => $today, 'due_on' => $today, 'amount' => self::between(Campaign::days($rest, $rule->days), $plan->started_on, $part->from_on, $today)]);
                }
            }

            $isSold && $plan->update(['status' => 'done']);
        }
    }

    /** A higher price can mean a higher fee, and the difference is due at once. A lower price changes nothing. */
    public function priced(int $listingId, int $value): void
    {
        foreach (FeePlan::query()->where(['listing_id' => $listingId, 'status' => 'running'])->lockForUpdate()->get() as $plan) {
            $rule = Rule::from($plan->rule);
            $fee = Price::query()->where('product_id', $plan->product_id)->where('starts_on', '<=', $plan->started_on)->orderByDesc('starts_on')->orderByDesc('id')->first()?->forHome($value, $rule->campaign);
            $most = (int) ($plan->rule['most'] ?? $plan->total);
            $full = $fee === null ? 0 : $rule->full($fee);

            if ($full > $most) {
                $plan->update(['rule' => [...$plan->rule, 'most' => $full]]);
                $plan->parts()->create(['due_on' => Product::today(), 'amount' => $full - $most]);
            }
        }
    }

    /** @param list<int> $each */
    private static function between(array $each, CarbonImmutable $start, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return array_sum(array_slice($each, (int) $start->diffInDays($from), (int) $from->diffInDays($to) + 1));
    }
}
