<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RunBilling extends Command
{
    protected $signature = 'billing:run';

    protected $description = 'Write the invoices that are due today, take them, and notice what is overdue';

    public function handle(Book $book, Post $post, Settings $settings, Stripe $stripe): int
    {
        $today = Product::today();

        foreach (FeePlan::query()->whereHas('parts', fn ($part) => $part->where('status', 'waiting')->where('due_on', '<=', $today))->distinct()->pluck('payer_id') as $payer) {
            rescue(fn () => $this->write((int) $payer, $book, $post, $settings));
        }

        // Someone opened the payment page and left. We go on trying their saved card.
        Bill::query()->where('status', 'open')->whereNull('try_at')->where('tries', '<', 5)->where('updated_at', '<', now()->subMinutes(40))->whereHas('payer', fn ($payer) => $payer->whereNotNull('method'))->update(['try_at' => now()]);
        $stripe->isReady() && Bill::query()->where('status', 'open')->where('try_at', '<=', now())->pluck('id')->each(fn (int $id) => Charge::dispatch($id));

        Bill::query()->with(['payer', 'lines'])->where('status', 'open')->whereNull('try_at')->where('due_on', '<', $today)->whereHas('payer', fn ($payer) => $payer->whereNull('method'))->each(function (Bill $bill) use ($post): void {
            $bill->update(['status' => 'late']);
            $post->late($bill);
        });

        // Stripe says when a page is closed. This is for the day that message is lost.
        Bill::query()->where('status', 'cart')->where('updated_at', '<', now()->subHours(3))->pluck('id')->each(fn (int $id) => $book->drop($id));

        return self::SUCCESS;
    }

    private function write(int $payerId, Book $book, Post $post, Settings $settings): void
    {
        DB::transaction(function () use ($payerId, $book, $post, $settings): void {
            $payer = Payer::query()->lockForUpdate()->findOrFail($payerId);
            $parts = FeePart::query()->with('plan')->where('status', 'waiting')->where('due_on', '<=', Product::today())->whereHas('plan', fn ($plan) => $plan->where('payer_id', $payerId))->orderBy('id')->get();
            $total = (int) $parts->sum('amount');

            if ($total < 50) {
                // Less than Stripe can take. It is not worth an email either.
                $parts->each(fn (FeePart $part) => $part->update(['status' => 'dropped']));

                return;
            }

            $bill = Bill::query()->create(['payer_id' => $payerId, 'kind' => Kind::Listing, 'status' => 'open', 'total' => $total, 'gst' => $book->gst($total), 'due_on' => $payer->method === null ? Product::today()->addDays((int) $settings->get('billing.pay-days')) : Product::today(), 'try_at' => $payer->method === null ? null : now()]);

            foreach ($parts as $part) {
                $when = $part->from_on === null ? 'the rest' : "{$part->from_on->format('j M')} to {$part->to_on?->format('j M')}";
                $bill->lines()->create(['product_id' => $part->plan->product_id, 'subject_id' => $part->plan->listing_id, 'words' => mb_substr("{$part->plan->words} ({$when})", 0, 250), 'amount' => $part->amount]);
                $part->update(['status' => 'billed', 'bill_id' => $bill->id]);
            }

            FeePlan::query()->whereKey($parts->pluck('fee_plan_id'))->where('status', 'running')->whereDoesntHave('parts', fn ($part) => $part->where('status', 'waiting'))->update(['status' => 'paid-up']);
            $book->issue($bill->load('lines'));
            $payer->method === null && $post->ask($bill);
        });
    }
}
