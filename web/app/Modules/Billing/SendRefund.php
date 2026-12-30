<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Asks Stripe to send money back. Trying again is safe: Stripe does it once. */
final class SendRefund implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800, 3600, 7200, 14400];

    /** @param string|null $extra a payment that came twice, with no refund of our own */
    public function __construct(public readonly ?int $refundId, public readonly ?string $extra = null) {}

    public function handle(Stripe $stripe, Refunds $refunds, Post $post): void
    {
        if ($this->extra !== null) {
            $stripe->post('refunds', ['payment_intent' => $this->extra, 'reason' => 'duplicate'], "extra-{$this->extra}");

            return;
        }

        $refund = Refund::query()->with('bill')->findOrFail($this->refundId);

        if ($refund->status !== 'waiting' || $refund->stripe_id !== null) {
            return;
        }

        // A lender paid. A person at SRE sends it there, and says so in Money.
        if (str_starts_with((string) $refund->bill->intent, Settlement::MARK)) {
            $post->refunded($refund);

            return;
        }

        try {
            $answer = $stripe->post('refunds', ['payment_intent' => $refund->bill->intent, 'amount' => $refund->amount, 'metadata' => ['refund' => $refund->id]], "refund-{$refund->id}");
        } catch (StripeRefused $problem) {
            $refunds->done($refund, 'failed', $problem->getMessage());

            return;
        }

        $refund->update(['stripe_id' => $answer['id']]);
        $refunds->done($refund, (string) $answer['status'], $answer['failure_reason'] ?? null);
        in_array($answer['status'], ['succeeded', 'pending'], true) && $post->refunded($refund);
    }
}
