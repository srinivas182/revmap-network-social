<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Platform\Audit\Audit;
use App\Platform\Events\EventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Stripe tells us here how a payment went. We always ask Stripe itself again before we believe a payment. */
final class NewsController
{
    public function __invoke(Request $request, Stripe $stripe, Book $book, Refunds $refunds, Audit $audit, ServiceNotes $notes): JsonResponse
    {
        // Switched off, as after saving new keys. We cannot check anything now, and Stripe tries again later by itself.
        abort_unless($stripe->isReady(), 503);

        $news = $stripe->news($request->getContent(), (string) $request->header('Stripe-Signature'));

        if ($news === null || ! isset($news['id'], $news['type'])) {
            // Said once, and never over good news, because anybody can knock here.
            $request->hasHeader('Stripe-Signature') && ! $notes->has('stripe') && $notes->write('stripe', 'Something reaches this address, but the signing secret (whsec_) saved here does not fit. Copy it again from the webhook in Stripe.');

            abort(400);
        }

        DB::transaction(function () use ($news, $stripe, $book, $refunds, $audit): void {
            if (DB::table('stripe_news')->insertOrIgnore(['id' => $news['id'], 'type' => mb_substr((string) $news['type'], 0, 80), 'created_at' => now()]) === 0) {
                return;
            }

            $about = (array) ($news['data']['object'] ?? []);
            $bill = Bill::query()->find((int) ($about['metadata']['bill'] ?? 0));

            match ($news['type']) {
                'checkout.session.completed', 'checkout.session.async_payment_succeeded', 'payment_intent.succeeded' => $bill === null ? null : self::look($bill, (string) ($about['object'] === 'payment_intent' ? $about['id'] : ($about['payment_intent'] ?? '')), $stripe, $book),
                'checkout.session.expired' => $bill?->session === ($about['id'] ?? null) ? ($bill?->status === 'cart' ? $book->drop($bill->id) : null) : null,
                'checkout.session.async_payment_failed' => $bill === null ? null : self::cameBack($bill),
                'payment_intent.payment_failed' => $bill !== null && is_numeric($about['metadata']['try'] ?? null) ? $book->fail($bill->id, (string) ($about['last_payment_error']['decline_code'] ?? $about['last_payment_error']['code'] ?? 'refused'), (int) $about['metadata']['try']) : null,
                'refund.updated', 'refund.failed' => ($refund = Refund::query()->where('stripe_id', $about['id'] ?? '')->first()) === null ? null : $refunds->done($refund, (string) ($about['status'] ?? ''), $about['failure_reason'] ?? null),
                'charge.dispute.created' => self::disputed((string) ($about['payment_intent'] ?? ''), true, $audit),
                'charge.dispute.closed' => ($about['status'] ?? '') === 'won' ? self::disputed((string) ($about['payment_intent'] ?? ''), false, $audit) : null,
                // The person ended the agreement in their bank's app. We ask before we take money again.
                'mandate.updated' => ($about['status'] ?? '') === 'inactive' ? Payer::query()->where('method->mandate', $about['id'] ?? '')->update(['method' => null]) : null,
                default => null,
            };
        });

        // Shown on the page of Stripe under Integrations, so HQ sees at once that the news arrives.
        $notes->write('stripe', 'Stripe reaches us. Its last news came on '.now('Australia/Melbourne')->format('j F Y, g:i a').'.');

        return response()->json(['ok' => true]);
    }

    public static function look(Bill $bill, string $payment, Stripe $stripe, Book $book): string
    {
        if ($payment === '') {
            return 'waiting';
        }

        $intent = $stripe->get('payment_intents/'.rawurlencode($payment).'?expand[]=payment_method&expand[]=latest_charge');

        if ((int) ($intent['metadata']['bill'] ?? 0) !== $bill->id) {
            return 'other';
        }

        if ($intent['status'] === 'succeeded') {
            return $book->settle($bill->id, $intent);
        }

        $intent['status'] === 'processing' && Bill::query()->whereKey($bill->id)->whereIn('status', ['cart', 'open', 'late'])->update(['status' => 'moving', 'try_at' => null, 'issued_on' => $bill->issued_on]);

        return $intent['status'] === 'processing' ? 'moving' : 'waiting';
    }

    /** A bank payment that failed days later. A new order goes back to waiting; an invoice stays to be paid. */
    private static function cameBack(Bill $bill): void
    {
        $bill->status === 'moving' && $bill->update(['status' => $bill->number === null ? 'cancelled' : 'open', 'problem' => 'Your bank did not allow it.']);
    }

    private static function disputed(string $payment, bool $isOpen, Audit $audit): void
    {
        $bill = Bill::query()->where('intent', $payment)->first();

        if ($bill !== null) {
            $bill->update(['problem' => $isOpen ? 'disputed' : null]);
            $audit->record($isOpen ? 'bill.disputed' : 'bill.dispute-won', "bill:{$bill->id}", after: ['number' => $bill->number]);
            app(EventRecorder::class)->record(new ReceiptChanged($bill->id));
        }
    }
}
