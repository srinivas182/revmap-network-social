<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Sends what we sold to the accountant's books. Each thing is sent once, and a failure is tried again. */
final class Xero
{
    public function __construct(private readonly Credentials $credentials) {}

    public function isReady(): bool
    {
        return $this->credentials->for('xero') !== null;
    }

    public function bill(Bill $bill): void
    {
        $keys = $this->keys();
        $payer = $bill->payer;

        if ($payer->xero_contact === null) {
            // Two agencies can have the same name. Xero does not allow that, so our number is in it.
            $answer = $this->send('Contacts', ['Contacts' => [['Name' => mb_substr($payer->name, 0, 200)." (SRE {$payer->id})", 'ContactNumber' => "SRE-{$payer->id}", 'EmailAddress' => $payer->email, 'TaxNumber' => $payer->abn]]], "contact-{$payer->id}");
            $payer->update(['xero_contact' => $answer['Contacts'][0]['ContactID']]);
        }

        if ($bill->xero_id === null) {
            $answer = $this->send('Invoices', ['Invoices' => [['Type' => 'ACCREC', 'Status' => 'AUTHORISED', 'InvoiceNumber' => $bill->number, 'Reference' => 'Social Real Estate', 'Contact' => ['ContactID' => $payer->xero_contact], 'Date' => $bill->issued_on?->toDateString(), 'DueDate' => ($bill->due_on ?? $bill->issued_on)?->toDateString(), 'CurrencyCode' => 'AUD', 'LineAmountTypes' => 'Inclusive', 'LineItems' => $bill->lines->map(fn (BillLine $line): array => self::line($line->words, $line->amount, $bill->gst > 0, $keys['sales_code']))->all()]]], "bill-{$bill->id}");
            $bill->update(['xero_id' => $answer['Invoices'][0]['InvoiceID'], 'xero_problem' => null]);
        }

        if ($bill->status === 'paid' && $bill->xero_paid_at === null) {
            $this->send('Payments', ['Payments' => [['Invoice' => ['InvoiceID' => $bill->xero_id], 'Account' => ['Code' => $keys['bank_code']], 'Date' => $bill->paid_at?->setTimezone('Australia/Melbourne')->toDateString(), 'Amount' => $bill->total / 100, 'Reference' => (string) $bill->intent]]], "paid-{$bill->id}");
            $bill->update(['xero_paid_at' => now(), 'xero_problem' => null]);
        }
    }

    public function refund(Refund $refund): void
    {
        $keys = $this->keys();
        $day = $refund->created_at->setTimezone('Australia/Melbourne')->toDateString();
        $note = $refund->xero_id ?? $this->send('CreditNotes', ['CreditNotes' => [['Type' => 'ACCRECCREDIT', 'Status' => 'AUTHORISED', 'CreditNoteNumber' => $refund->number, 'Reference' => $refund->bill->number, 'Contact' => ['ContactID' => $refund->bill->payer->xero_contact], 'Date' => $day, 'CurrencyCode' => 'AUD', 'LineAmountTypes' => 'Inclusive', 'LineItems' => [self::line($refund->reason, $refund->amount, $refund->gst > 0, $keys['sales_code'])]]]], "refund-{$refund->id}")['CreditNotes'][0]['CreditNoteID'];
        $this->send('Payments', ['Payments' => [['CreditNote' => ['CreditNoteID' => $note], 'Account' => ['Code' => $keys['bank_code']], 'Date' => $day, 'Amount' => $refund->amount / 100]]], "refund-paid-{$refund->id}");
        // Set last. If the payment fails, both are asked again with the same words, and Xero does each once.
        $refund->update(['xero_id' => $note, 'xero_problem' => null]);
    }

    /** @return array<string, mixed> */
    private static function line(string $words, int $cents, bool $hasGst, string $account): array
    {
        return ['Description' => $words, 'Quantity' => 1, 'UnitAmount' => $cents / 100, 'AccountCode' => $account, 'TaxType' => $hasGst ? 'OUTPUT' : 'EXEMPTOUTPUT'];
    }

    /** @return array<string, string> */
    private function keys(): array
    {
        return $this->credentials->for('xero') ?? throw new RuntimeException('Xero is not switched on.');
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function send(string $what, array $with, string $once): array
    {
        $answer = Http::withToken($this->token())->withHeaders(['Idempotency-Key' => "sre-{$once}-".substr(hash('sha256', (string) json_encode($with)), 0, 12)])->timeout(30)->connectTimeout(8)->withoutRedirecting()->acceptJson()->post("https://api.xero.com/api.xro/2.0/{$what}?summarizeErrors=true", $with);

        if ($answer->status() === 400) {
            throw new RuntimeException(mb_substr((string) ($answer->json('Elements.0.ValidationErrors.0.Message') ?? $answer->json('Message') ?? 'Xero refused this.'), 0, 190));
        }

        return (array) $answer->throw()->json();
    }

    private function token(): string
    {
        $keys = $this->keys();

        return Cache::remember('xero.token.'.hash('sha256', $keys['client_id'].$keys['client_secret']), 1500, fn (): string => (string) Http::withBasicAuth($keys['client_id'], $keys['client_secret'])->asForm()->timeout(20)->connectTimeout(8)
            ->post('https://identity.xero.com/connect/token', ['grant_type' => 'client_credentials', 'scope' => 'accounting.invoices accounting.payments accounting.contacts'])->throw()->json('access_token'));
    }
}
