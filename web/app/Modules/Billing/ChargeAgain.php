<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Buys the next months from a saved card. When the card says no, nothing is owed: the order is dropped and the person is told. */
final class ChargeAgain implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $billId) {}

    public function uniqueId(): string
    {
        return (string) $this->billId;
    }

    public function handle(Stripe $stripe, Book $book): void
    {
        $bill = Bill::query()->with(['payer', 'lines'])->findOrFail($this->billId);
        $method = $bill->payer->method;

        if ($bill->status !== 'cart' || $method === null) {
            $book->drop($bill->id);

            return;
        }

        try {
            // No answer throws, and the next try asks with the same key, so it can never be taken twice.
            $intent = $stripe->post('payment_intents', [
                'amount' => $bill->total, 'currency' => 'aud', 'customer' => $bill->payer->stripe_customer, 'payment_method' => $method['id'], 'allowed_payment_method_types' => [$method['type']], 'confirm' => true, 'off_session' => true,
                'description' => mb_substr($bill->words(), 0, 240), 'metadata' => ['bill' => $bill->id, 'try' => 'again'], 'expand' => ['payment_method', 'latest_charge'],
            ], "bill-{$bill->id}-again");
        } catch (StripeRefused) {
            $book->drop($bill->id);

            return;
        }

        $intent['status'] === 'succeeded' ? $book->settle($bill->id, $intent) : $book->drop($bill->id);
    }
}
