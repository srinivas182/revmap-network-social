<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Support\Str;

/** The emails about money. Each says what happened, what is next, and has one button. */
final class Post
{
    public function __construct(private readonly Messenger $messenger) {}

    public function paid(Bill $bill): void
    {
        $this->send($bill, "Paid: {$this->money($bill)}", 'Thank you, it is paid', ["We received {$this->money($bill)} for {$bill->words()}.", $bill->paid_with === null ? '' : "Paid with: {$bill->paid_with}."], 'See the invoice', "Invoice {$bill->number}");
    }

    /** For a payer with no saved card or bank account. */
    public function ask(Bill $bill): void
    {
        $this->send($bill, "{$this->money($bill)} to pay by {$bill->due_on?->format('j F')}", 'You have an invoice to pay', ["{$this->money($bill)} for {$bill->words()}.", "Please pay by {$bill->due_on?->format('j F')}."], 'Pay now', "Invoice {$bill->number}");
    }

    public function failed(Bill $bill): void
    {
        $next = $bill->try_at?->setTimezone('Australia/Melbourne')->format('l j F');
        $this->send($bill, "Your payment of {$this->money($bill)} did not work", 'Your payment did not work', [
            "We could not take {$this->money($bill)} for {$bill->words()}.", self::why($bill->problem),
            $next === null ? 'We will not try again by ourselves. Your homes stay on the site, but new ones wait until this is paid.' : "We try again on {$next}. Or pay now with another card.",
        ], 'Pay now', "Invoice {$bill->number}");
    }

    public function late(Bill $bill): void
    {
        $this->send($bill, "{$this->money($bill)} is overdue", 'Your invoice is overdue', ["{$this->money($bill)} for {$bill->words()} was due on {$bill->due_on?->format('j F')}.", 'Your homes stay on the site, but new ones wait until this is paid.'], 'Pay now', "Invoice {$bill->number}");
    }

    public function refunded(Refund $refund): void
    {
        $this->send($refund->bill, 'We sent '.Bill::money($refund->amount).' back', 'Your money is on its way back', [Bill::money($refund->amount)." from invoice {$refund->bill->number}.", $refund->reason, 'It goes to the card or account you paid with. Banks can take up to 10 working days.'], 'See the invoice', "Refund {$refund->number}");
    }

    private function money(Bill $bill): string
    {
        return Bill::money($bill->total);
    }

    /** The bank's own reason, in words that help. */
    public static function why(?string $code): string
    {
        return match ($code) {
            'insufficient_funds' => 'There was not enough money in the account.', 'expired_card' => 'The card has expired.', 'incorrect_cvc', 'incorrect_number' => 'The card details were not right.',
            'authentication_required' => 'Your bank wants you to approve it yourself.', 'invalid_authorization', 'mandate_invalid', 'debit_not_authorized' => 'The agreement with your bank has ended.',
            default => 'Your bank did not allow it.',
        };
    }

    /** @param list<string> $lines */
    private function send(Bill $bill, string $subject, string $title, array $lines, string $button, string $note): void
    {
        if ($this->messenger->canEmail()) {
            $this->messenger->email($bill->payer->email, new Letter($subject, $title, Str::before($bill->payer->name, ' '), array_values(array_filter($lines)), button: $button, link: url("/billing/{$bill->id}"), note: $note));
        }
    }
}
