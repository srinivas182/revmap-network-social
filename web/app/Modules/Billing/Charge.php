<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Takes an invoice from the card or bank account the person agreed to. */
final class Charge implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $billId) {}

    public function uniqueId(): string
    {
        return (string) $this->billId;
    }

    public function handle(Stripe $stripe, Book $book): void
    {
        $bill = Bill::query()->with(['payer', 'lines'])->findOrFail($this->billId);
        $method = $bill->payer->method;

        if ($bill->status !== 'open' || $bill->try_at === null || $method === null) {
            return;
        }

        try {
            $intent = $stripe->post('payment_intents', [
                'amount' => $bill->total, 'currency' => 'aud', 'customer' => $bill->payer->stripe_customer, 'payment_method' => $method['id'], 'allowed_payment_method_types' => [$method['type']], 'mandate' => $method['mandate'],
                'confirm' => true, 'off_session' => true, 'description' => mb_substr("{$bill->number}: {$bill->words()}", 0, 240), 'metadata' => ['bill' => $bill->id, 'try' => $bill->tries], 'expand' => ['payment_method', 'latest_charge'],
            ], "bill-{$bill->id}-try-{$bill->tries}");
        } catch (StripeRefused $problem) {
            $book->fail($bill->id, $problem->reason ?? 'refused', $bill->tries);

            return;
        } catch (Throwable $problem) {
            // No answer. The next look asks again with the same words, so it can never be taken twice.
            report($problem);

            return;
        }

        match ($intent['status']) {
            'succeeded' => $book->settle($bill->id, $intent),
            // A bank can need some days. Stripe tells us.
            'processing' => Bill::query()->whereKey($bill->id)->where('status', 'open')->update(['status' => 'moving', 'try_at' => null]),
            default => $book->fail($bill->id, 'authentication_required', $bill->tries),
        };
    }
}
