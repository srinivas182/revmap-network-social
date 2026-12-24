<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Payer;
use App\Modules\Integrations\Contracts\Credentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->keys = ['client_id' => 'id', 'client_secret' => 'secret', 'sales_code' => '200', 'bank_code' => '615'];
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'xero' ? $this->keys : null);
    $this->asked = [];
    $this->broken = false;
    Http::fake(function ($request) {
        $what = Str::before(basename(parse_url($request->url(), PHP_URL_PATH)), '?');
        $this->asked[] = [$what, $request->data(), $request->header('Idempotency-Key')[0] ?? null];

        return match (true) {
            $what === 'token' => Http::response(['access_token' => 'one']),
            $this->broken && $what === 'Payments' => Http::response(['Elements' => [['ValidationErrors' => [['Message' => 'Account code 615 is not valid']]]]], 400),
            default => Http::response([$what => [['ContactID' => 'c1', 'InvoiceID' => 'i1', 'CreditNoteID' => 'n1']]]),
        };
    });
    $payer = Payer::query()->create(['user_id' => User::factory()->create()->id, 'name' => 'Bay Realty', 'email' => 'bay@example.test', 'abn' => '51824753556']);
    $this->bill = Bill::query()->create(['payer_id' => $payer->id, 'kind' => 'listing', 'number' => 'SRE-00001', 'status' => 'paid', 'total' => 40000, 'gst' => 3636, 'issued_on' => '2027-01-20', 'due_on' => '2027-01-20', 'paid_at' => '2027-01-20 15:00:00', 'intent' => 'pi_1']);
    $this->bill->lines()->create(['words' => 'Extended Sale: 1 Bay Road', 'amount' => 40000]);
    $this->to = fn (string $what): array => array_values(array_filter($this->asked, fn (array $one): bool => $one[0] === $what));
});

it('sends an invoice, its payment and a refund once', function (): void {
    $refund = $this->bill->refunds()->create(['number' => 'SRE-R00001', 'amount' => 10000, 'gst' => 909, 'reason' => 'Listed twice', 'status' => 'done']);
    $this->artisan('billing:xero');
    $this->artisan('billing:xero');
    expect(($this->to)('Contacts'))->toHaveCount(1)->and(($this->to)('Invoices'))->toHaveCount(1)->and(($this->to)('Payments'))->toHaveCount(2)->and(($this->to)('CreditNotes'))->toHaveCount(1)->and($refund->refresh()->xero_id)->toBe('n1');
    $sent = ($this->to)('Invoices')[0][1]['Invoices'][0];
    expect($sent)->toMatchArray(['InvoiceNumber' => 'SRE-00001', 'LineAmountTypes' => 'Inclusive'])->and($sent['LineItems'][0])->toMatchArray(['UnitAmount' => 400, 'AccountCode' => '200', 'TaxType' => 'OUTPUT'])
        // Paid at 3 pm in London time is already the next day in Melbourne.
        ->and(($this->to)('Payments')[0][1]['Payments'][0])->toMatchArray(['Amount' => 400, 'Date' => '2027-01-21']);
});

it('keeps the reason, and tries again with the same words', function (): void {
    $this->broken = true;
    $this->artisan('billing:xero');
    expect($this->bill->refresh()->only(['xero_id', 'xero_problem']))->toBe(['xero_id' => 'i1', 'xero_problem' => 'Account code 615 is not valid']);
    $this->broken = false;
    $this->artisan('billing:xero');
    expect($this->bill->refresh()->xero_problem)->toBeNull()->and(($this->to)('Invoices'))->toHaveCount(1)->and(array_unique(array_column(($this->to)('Payments'), 2)))->toHaveCount(1);
});

it('does nothing while Xero is off', function (): void {
    $this->keys = null;
    $this->artisan('billing:xero');
    expect($this->asked)->toBe([]);
});
