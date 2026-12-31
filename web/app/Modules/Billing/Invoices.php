<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** Writes one invoice for everything that a payer owes today. */
final readonly class Invoices
{
    public function __construct(private Book $book, private Post $post, private Settings $settings) {}

    public function write(int $payerId): void
    {
        DB::transaction(function () use ($payerId): void {
            $payer = Payer::query()->lockForUpdate()->findOrFail($payerId);
            $month = Product::today()->startOfMonth();

            // One bill for each month, also when this did not run on the first day.
            if ($payer->monthly_limit !== null && $payer->monthly_on?->gte($month)) {
                return;
            }

            $until = $payer->monthly_limit === null ? Product::today() : $month;
            $payer->monthly_limit === null || $payer->update(['monthly_on' => Product::today()]);
            $parts = FeePart::query()->with('plan')->where('status', 'waiting')->where('due_on', '<=', $until)->whereHas('plan', fn ($plan) => $plan->where('payer_id', $payerId))->orderBy('id')->get();
            $total = (int) $parts->sum('amount');

            if ($total < 50) {
                // Less than Stripe can take. It is not worth an email either.
                $parts->each(fn (FeePart $part) => $part->update(['status' => 'dropped']));

                return;
            }

            $bill = Bill::query()->create(['payer_id' => $payerId, 'kind' => Kind::Listing, 'status' => 'open', 'total' => $total, 'gst' => $this->book->gst($total), 'due_on' => $payer->method === null ? Product::today()->addDays((int) $this->settings->get('billing.pay-days')) : Product::today(), 'try_at' => $payer->method === null ? null : now()]);

            foreach ($parts as $part) {
                $when = $part->is_first ? 'first payment' : ($part->from_on === null ? ($part->why ?? 'the rest, after '.Campaign::REST_AFTER.' days') : "{$part->from_on->format('j M')} to {$part->to_on?->format('j M')}");
                $bill->lines()->create(['product_id' => $part->plan->product_id, 'subject_id' => $part->plan->listing_id, 'words' => mb_substr("{$part->plan->words} ({$when})", 0, 250), 'amount' => $part->amount]);
                $part->update(['status' => 'billed', 'bill_id' => $bill->id]);
            }

            $this->book->issue($bill->load('lines'));
            $payer->method === null && $this->post->ask($bill);
        });
    }
}
