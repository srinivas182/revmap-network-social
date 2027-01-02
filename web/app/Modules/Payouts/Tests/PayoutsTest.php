<?php

declare(strict_types=1);

namespace App\Modules\Payouts\Tests;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Modules\Ledger\Books;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Messages\LetterMail;
use App\Modules\Payouts\Batch;
use App\Modules\Payouts\PayoutAnswers;
use App\Modules\Payouts\Profile;
use App\Modules\Payouts\Registry;
use App\Modules\Payouts\SendBatch;
use App\Modules\Payouts\Tax;
use App\Modules\Payouts\TaxPaper;
use App\Modules\Payouts\Withdrawal;
use App\Modules\People\People;
use App\Platform\Answers\Asker;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-05 10:00', 'Australia/Melbourne'));
    Mail::fake();
    // A small Stripe: it keeps what it gets, gives the old answer to the same words, and knows how much money SRE has.
    $this->bank = (object) ['accounts' => [], 'transfers' => [], 'payouts' => [], 'once' => [], 'money' => 1_000_000, 'ready' => true, 'country' => 'AU', 'noBank' => [], 'break' => null, 'calls' => [], 'register' => ['Abn' => '51824753556', 'AbnStatus' => 'Active', 'EntityName' => 'PRICE, DANIEL', 'EntityTypeName' => 'Individual/Sole Trader', 'Gst' => '']];
    Http::preventStrayRequests();
    Http::fake(['abr.business.gov.au/*' => fn () => Http::response('callback('.json_encode($this->bank->register).')'), 'api.stripe.com/*' => function (HttpRequest $request) {
        $bank = $this->bank;
        $path = (string) str((string) parse_url($request->url(), PHP_URL_PATH))->after('/v1/');
        $isPost = $request->method() === 'POST';
        $bank->calls[] = $request->method().' '.$path;
        $as = $request->header('Stripe-Account')[0] ?? null;
        $no = fn (string $code, string $words) => [400, ['error' => ['code' => $code, 'message' => $words]]];
        $done = function () use ($request, $path, $bank, $isPost, $as, $no): array {
            if ($path === 'account') {
                return [200, ['id' => 'acct_sre', 'country' => $bank->country]];
            }
            if ($path === 'accounts' && $isPost) {
                if ($bank->closed ?? false) {
                    return $no('', 'You can only create new accounts if you have signed up for Connect.');
                }
                expect($request['country'])->toBe('AU');
                $bank->told[] = $request->data();
                if (($bank->picky ?? false) && isset($request['business_profile'])) {
                    return $no('', 'Invalid postcode.');
                }
                // The rule of Stripe for an account in Australia, in its own words (2 January 2027).
                if (($request['tos_acceptance']['service_agreement'] ?? '') !== 'recipient' && ! isset($request['capabilities']['card_payments'])) {
                    return $no('', 'When requesting the `transfers` capability for accounts in AU, you must either specify the `recipient` service agreement, or request the `card_payments` capability along with `transfers`.');
                }
                $id = 'acct_'.(count($bank->accounts) + 1);

                return [200, $bank->accounts[$id] = ['id' => $id]];
            }
            if (str_ends_with($path, '/login_links') || $path === 'account_links') {
                return [200, ['url' => 'https://connect.stripe.com/setup/x']];
            }
            if (str_starts_with($path, 'accounts/')) {
                return isset($bank->accounts[substr($path, 9)]) ? [200, ['payouts_enabled' => $bank->ready, 'capabilities' => ['transfers' => $bank->ready ? 'active' : 'pending'], 'requirements' => ['currently_due' => $bank->ready ? [] : ['external_account']]]] : $no('account_invalid', 'No such account');
            }
            if ($path === 'transfers' && $isPost) {
                expect($request['currency'])->toBe('aud');
                if ($request['amount'] > $bank->money) {
                    return $no('balance_insufficient', 'You have insufficient available funds');
                }
                $bank->money -= (int) $request['amount'];
                $id = 'tr_'.(count($bank->transfers) + 1);

                return [200, $bank->transfers[$id] = ['id' => $id, 'amount' => (int) $request['amount'], 'transfer_group' => $request['transfer_group'], 'reversed' => false]];
            }
            if ($path === 'transfers') {
                return [200, ['data' => array_values(array_filter($bank->transfers, fn (array $one): bool => $one['transfer_group'] === $request['transfer_group']))]];
            }
            if (str_ends_with($path, '/reversals')) {
                $id = explode('/', $path)[1];
                $bank->transfers[$id]['reversed'] = true;
                $bank->money += $bank->transfers[$id]['amount'];

                return [200, ['id' => 'trr_1']];
            }
            if (str_starts_with($path, 'transfers/')) {
                return [200, $bank->transfers[substr($path, 10)]];
            }
            if ($path === 'payouts' && $isPost) {
                if (in_array($as, $bank->noBank, true)) {
                    return $no('account_closed', 'The bank account is closed');
                }
                $id = 'po_'.(count($bank->payouts) + 1);

                return [200, $bank->payouts[$id] = ['id' => $id, 'as' => $as, 'status' => 'pending', 'amount' => (int) $request['amount'], 'metadata' => $request['metadata']]];
            }
            if ($path === 'payouts') {
                return [200, ['data' => array_values(array_filter($bank->payouts, fn (array $one): bool => $one['as'] === $as))]];
            }

            return [200, $bank->payouts[substr($path, 8)]];
        };
        $key = $isPost ? $request->header('Idempotency-Key')[0] : null;
        $answer = $key !== null && isset($bank->once[$key]) ? $bank->once[$key] : $done();
        $key === null || $bank->once[$key] = $answer;

        // The step was done, and then the line went dead. This is how money gets paid twice elsewhere.
        if ($bank->break !== null && $isPost && $path === $bank->break) {
            $bank->break = null;

            throw new ConnectionException('The line went dead');
        }

        return Http::response($answer[1], $answer[0]);
    }]);
    $this->keys = ['bank-file' => ['account_name' => 'Social Real Estate Pty Ltd', 'bsb' => '062-000', 'number' => '87654321', 'bank' => 'CBA', 'user_id' => '301500', 'balance' => 'No'], 'abn-lookup' => ['guid' => 'g']];
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $this->keys[$service] ?? null);
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['module.payouts', 'payouts.send', 'wallet.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    foreach (['payouts.accountant' => 'Sample Accountants, 1 April 2027', 'billing.seller-name' => 'Sample SRE Pty Ltd', 'billing.seller-abn' => '51824753556'] as $key => $value) {
        app(Settings::class)->set($key, $value, 'test');
    }

    $this->form = ['kind' => 'person', 'tax' => 'hobby', 'name' => 'Daniel Price', 'street' => '1 Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'holder' => 'D Price', 'bsb' => '063-000', 'number' => '1234 5678', 'signed' => 'Daniel Price', 'agree' => true];
    $this->member = function (int $cents, array $form = [], string $name = 'Daniel Price'): User {
        $user = User::factory()->create(['name' => $name]);
        app(Ledger::class)->stand("correction:{$user->id}", [new Balance(Account::Ready, $cents, $user->id, 'Test'), new Balance(Account::Sre, -$cents)], 'correction', 'Test');
        $this->actingAs($user)->post('/payout/details', [...$this->form, ...$form])->assertSessionHasNoErrors();
        Profile::query()->where('user_id', $user->id)->update(['bank_at' => now()->subDays(10)]);

        return $user;
    };
    $this->staff = function (string $name): User {
        $user = User::factory()->create(['name' => $name, 'is_staff' => true]);
        app(People::class)->add($user, Role::Admin, null, 'active');

        return $user;
    };
    [$this->ann, $this->bob, $this->cat] = [($this->staff)('Ann'), ($this->staff)('Bob'), ($this->staff)('Cat')];
    $this->pay = function (): Batch {
        $this->actingAs($this->ann)->post('/admin/payouts/prepare', ['ids' => Withdrawal::query()->where('status', 'asked')->pluck('id')->all()])->assertSessionHasNoErrors();
        $batch = Batch::query()->latest('id')->firstOrFail();
        $this->actingAs($this->bob)->post("/admin/payouts/batches/{$batch->id}/agree")->assertSessionHasNoErrors();

        return $batch->refresh();
    };
    $this->arrive = fn (Batch $batch) => $this->actingAs($this->bob)->post("/admin/payouts/batches/{$batch->id}/paid", ['receipt' => 'CBA-7781'])->assertSessionHasNoErrors();
    // This member went through the pages of Stripe some days ago.
    $this->withStripe = function (User $user): void {
        $this->keys += ['stripe' => ['secret_key' => 'sk_test_1'], 'stripe-connect' => []];
        $this->actingAs($user)->post('/payout/stripe')->assertRedirect('https://connect.stripe.com/setup/x');
        $this->get('/payout/stripe/back')->assertRedirect('/payout');
        Profile::query()->where('user_id', $user->id)->update(['stripe_at' => now()->subDays(10)]);
    };
    $this->sums = fn (User $user): array => app(Ledger::class)->of($user->id);
});

it('works out tax for each path', function (array $form, array $register, int $gross, array $want): void {
    $this->bank->register = [...$this->bank->register, ...$register];
    $user = ($this->member)(1000000, $form);
    Profile::query()->update(['status' => 'ok']);
    $this->actingAs($user)->getJson("/payout/sum?cents={$gross}")->assertOk()->assertJson($want);
    expect(app(Tax::class)->of(Profile::query()->sole(), $gross)['paper'])->toBe($want['held'] === 0 && ($register['Gst'] ?? '') !== '' ? 'invoice' : 'note');
})->with([
    'hobby, nothing held' => [['tax' => 'hobby'], [], 30000, ['held' => 0, 'gst' => 0, 'net' => 30000]],
    'no ABN, above the limit' => [['tax' => 'none'], [], 10000, ['held' => 4700, 'gst' => 0, 'net' => 5300]],
    'no ABN, at the limit' => [['tax' => 'none'], [], 7500, ['held' => 0, 'gst' => 0, 'net' => 7500]],
    'sole trader without GST' => [['tax' => 'abn', 'abn' => '51 824 753 556'], [], 30000, ['held' => 0, 'gst' => 0, 'net' => 30000]],
    'company with GST inside' => [['kind' => 'company', 'name' => 'Price Pty Ltd', 'holder' => 'Price Pty Ltd', 'abn' => '51824753556'], ['EntityName' => 'PRICE PTY LTD', 'EntityTypeName' => 'Australian Private Company', 'Gst' => '2020-01-01'], 11000, ['held' => 0, 'gst' => 0, 'net' => 11000]],
    'trust with GST' => [['kind' => 'trust', 'name' => 'Price Trust', 'holder' => 'Price', 'abn' => '51824753556'], ['EntityName' => 'Price Trust', 'EntityTypeName' => 'Discretionary Trading Trust', 'Gst' => '2020-01-01'], 11000, ['held' => 0, 'net' => 11000]],
    'charity without GST' => [['kind' => 'charity', 'name' => 'Price Surf Club', 'holder' => 'Price Surf Club', 'abn' => '51824753556'], ['EntityName' => 'Price Surf Club', 'EntityTypeName' => 'Other Incorporated Entity'], 5000, ['held' => 0, 'net' => 5000]],
]);

it('counts small payments together, so splitting does not avoid tax', function (): void {
    $user = ($this->member)(20000, ['tax' => 'none']);
    $this->actingAs($user)->post('/payout', ['amount' => 7000])->assertSessionHasNoErrors();
    ($this->pay)();
    $this->actingAs($user)->post('/payout', ['amount' => 7000])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->orderBy('id')->pluck('held')->all())->toBe([0, 3290]);
});

it('takes the money out of the wallet at once, and never more than there is', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout', ['amount' => 10001])->assertSessionHasErrors('amount');
    $this->post('/payout', ['amount' => 1000])->assertSessionHasErrors(['amount' => 'The smallest payment is $20.']);
    $this->post('/payout', ['amount' => 6000])->assertSessionHasNoErrors();
    expect(($this->sums)($user))->toMatchArray(['ready' => 4000, 'leaving' => 6000]);
    // A new reward need not wait for the first payment (Neha, 30 December 2026). The wallet still says no to more than there is.
    $this->post('/payout', ['amount' => 4001])->assertSessionHasErrors('amount');
    $this->post('/payout', ['amount' => 4000])->assertSessionHasNoErrors();
    expect(($this->sums)($user))->toMatchArray(['ready' => 0, 'leaving' => 10000]);
    [$one, $two] = Withdrawal::query()->orderBy('id')->get()->all();
    $this->post("/payout/{$two->id}/cancel")->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create())->post("/payout/{$one->id}/cancel")->assertNotFound();
    $this->actingAs($user)->post("/payout/{$one->id}/cancel")->assertSessionHasNoErrors();
    expect(($this->sums)($user))->toMatchArray(['ready' => 10000, 'leaving' => 0])->and($one->refresh()->status)->toBe('cancelled');
    app(Settings::class)->set('payouts.most', 50, 'test');
    $this->post('/payout', ['amount' => 6000])->assertSessionHasErrors('amount');
});

it('pays only when one person prepares and another agrees', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout', ['amount' => 6000]);
    $this->actingAs($this->ann)->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->sole()->id]])->assertSessionHasNoErrors();
    $batch = Batch::query()->sole();
    $this->post("/admin/payouts/batches/{$batch->id}/agree")->assertSessionHasErrors('amount');
    expect($batch->refresh()->status)->toBe('prepared');
    // The database refuses it too, whatever the code does.
    expect(fn () => DB::transaction(fn () => $batch->update(['agreed_by' => $this->ann->id])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $batch->refresh()->update(['status' => 'sending'])))->toThrow(QueryException::class);
    $this->actingAs($this->bob)->post("/admin/payouts/batches/{$batch->id}/agree")->assertSessionHasNoErrors();
    expect($batch->refresh()->status)->toBe('sent');
    $this->artisan('payouts:follow');
    expect(Withdrawal::query()->sole()->status)->toBe('sent')->and($batch->refresh()->status)->toBe('sent');
    $this->post("/admin/payouts/batches/{$batch->id}/paid", ['receipt' => ''])->assertSessionHasErrors('receipt');
    ($this->arrive)($batch);
    $this->post("/admin/payouts/batches/{$batch->id}/paid", ['receipt' => 'CBA-7781'])->assertSessionHasErrors('receipt');
    expect(($this->sums)($user))->toMatchArray(['ready' => 4000, 'leaving' => 0, 'paid' => 6000])->and($batch->refresh()->status)->toBe('done')->and(app(Books::class)->prove()['problems'])->toBe([]);
    $paper = TaxPaper::query()->sole();
    expect($paper->number())->toBe('SRE-R000001')->and($paper->kind)->toBe('note');
    $this->actingAs($user)->get("/payout/papers/{$paper->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->cat)->get("/payout/papers/{$paper->id}")->assertNotFound();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($user->email) && $mail->letter->subject === '$60 is in your bank');
});

it('needs three people for a large payment, and nobody pays themselves', function (): void {
    $user = ($this->member)(800000);
    $this->actingAs($user)->post('/payout', ['amount' => 600000])->assertSessionHasNoErrors();
    $batch = ($this->pay)();
    expect($batch->status)->toBe('prepared')->and($batch->needs)->toBe(2);
    $this->actingAs($this->bob)->post("/admin/payouts/batches/{$batch->id}/agree")->assertSessionHasErrors('amount');
    $this->actingAs($this->cat)->post("/admin/payouts/batches/{$batch->id}/agree")->assertSessionHasNoErrors();
    expect($batch->refresh()->status)->toBe('sent');

    app(Ledger::class)->stand('correction:ann', [new Balance(Account::Ready, 9000, $this->ann->id), new Balance(Account::Sre, -9000)], 'correction', 'Test');
    $this->actingAs($this->ann)->post('/payout/details', [...$this->form, 'number' => '99999999'])->assertSessionHasNoErrors();
    Profile::query()->update(['bank_at' => now()->subDays(10)]);
    $this->post('/payout', ['amount' => 9000])->assertSessionHasNoErrors();
    $this->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->where('user_id', $this->ann->id)->sole()->id]])->assertSessionHasErrors('ids');
});

it('makes a bank file that every bank in Australia reads', function (): void {
    foreach ([['number' => '12345678', 'holder' => 'D Price', 6000], ['number' => '555555555', 'holder' => "D\u{e9}irdre O\u{2019}Price", 7050]] as $form) {
        $cents = array_pop($form);
        $user = ($this->member)(10000, $form);
        Profile::query()->update(['status' => 'ok']);
        $this->actingAs($user)->post('/payout', ['amount' => $cents])->assertSessionHasNoErrors();
    }
    $batch = ($this->pay)();
    $this->actingAs(($this->member)(0, ['number' => '1111122']))->get("/admin/payouts/batches/{$batch->id}/file")->assertNotFound();
    $answer = $this->actingAs($this->bob)->get("/admin/payouts/batches/{$batch->id}/file")->assertOk()->assertDownload("SRE-{$batch->number()}.aba");
    $lines = explode("\r\n", rtrim($answer->getContent(), "\r\n"));
    expect($lines)->toHaveCount(4)->and(array_unique(array_map(strlen(...), $lines)))->toBe([120])
        ->and($lines[0])->toStartWith('0                 01CBA       Social Real Estate Pty Ltd301500SRE P')->and(substr($lines[0], 74, 6))->toBe('050427')
        ->and($lines[1])->toStartWith('1063-000 12345678 500000006000D Price                         SRE W')->and(substr($lines[1], 80, 40))->toBe('062-000 87654321Social Real Esta00000000')
        ->and($lines[2])->toContain('555555555 500000007050Deirdre O\'Price')
        ->and($lines[3])->toStartWith('7999-999            000001305000000130500000000000')->and(substr($lines[3], 74, 6))->toBe('000002');
    $this->keys['bank-file']['balance'] = 'Yes';
    $lines = explode("\r\n", rtrim($this->get("/admin/payouts/batches/{$batch->id}/file")->getContent(), "\r\n"));
    expect($lines)->toHaveCount(5)->and($lines[3])->toStartWith('1062-000 87654321 130000013050')->and(substr($lines[4], 20, 30))->toBe('000000000000000130500000013050')->and($batch->refresh()->files)->toBe(2);
    expect($this->get("/admin/payouts/batches/{$batch->id}/file?as=table")->assertOk()->streamedContent())->toContain('063-000', '12345678', '60.00', '70.50');
    ($this->arrive)($batch);
    // A file that is paid cannot be downloaded again.
    $this->get("/admin/payouts/batches/{$batch->id}/file")->assertNotFound();
});

it('refuses account numbers and BSBs that cannot be real', function (array $form, string $field): void {
    $user = User::factory()->create(['name' => 'Daniel Price']);
    $this->actingAs($user)->post('/payout/details', [...$this->form, ...$form])->assertSessionHasErrors($field);
    expect(Profile::query()->count())->toBe(0);
})->with([
    'BSB too short' => [['bsb' => '0630'], 'bsb'], 'BSB with letters' => [['bsb' => 'ABC-000'], 'bsb'], 'BSB of zeros' => [['bsb' => '000-000'], 'bsb'], 'no BSB' => [['bsb' => ''], 'bsb'],
    'number too short' => [['number' => '1234'], 'number'], 'number with 10' => [['number' => '1234567890'], 'number'], 'number of zeros' => [['number' => '00000000'], 'number'], 'letters in the number' => [['number' => '12E45678'], 'number'], 'no name' => [['holder' => ''], 'holder'],
]);

it('puts the money back when the bank could not pay one of them, now or days later', function (): void {
    [$good, $wrong] = [($this->member)(10000), ($this->member)(10000, ['number' => '55555555'])];
    foreach ([$good, $wrong] as $user) {
        $this->actingAs($user)->post('/payout', ['amount' => 5000]);
    }
    $batch = ($this->pay)();
    $one = Withdrawal::query()->where('user_id', $wrong->id)->sole();
    $this->post("/admin/payouts/{$one->id}/returned", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/admin/payouts/{$one->id}/returned", ['reason' => 'The bank does not know this account'])->assertSessionHasNoErrors();
    expect(($this->sums)($wrong))->toMatchArray(['ready' => 10000, 'leaving' => 0])->and($batch->refresh()->status)->toBe('sent');
    ($this->arrive)($batch);
    expect(($this->sums)($wrong)['paid'])->toBe(0)->and(($this->sums)($good)['paid'])->toBe(5000)->and($batch->refresh()->status)->toBe('done');
    $this->travel(3)->days();
    $paid = Withdrawal::query()->where('user_id', $good->id)->sole();
    foreach ([1, 2] as $press) {
        $this->post("/admin/payouts/{$paid->id}/returned", ['reason' => 'The account is closed']);
    }
    expect(($this->sums)($good))->toMatchArray(['ready' => 10000, 'paid' => 0])->and(TaxPaper::query()->orderBy('id')->pluck('kind')->all())->toBe(['note', 'adjustment'])->and((int) TaxPaper::query()->sum('net'))->toBe(0)->and(app(Books::class)->prove()['problems'])->toBe([]);
    expect(fn () => DB::transaction(fn () => TaxPaper::query()->update(['net' => 1])))->toThrow(QueryException::class);
});

it('takes back a file that the bank did not pay', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout', ['amount' => 5000]);
    $batch = ($this->pay)();
    $this->post("/admin/payouts/batches/{$batch->id}/stop", ['reason' => 'The bank did not take the file'])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->sole()->status)->toBe('asked')->and($batch->refresh()->status)->toBe('back')->and(($this->sums)($user)['leaving'])->toBe(5000);
    $this->post("/admin/payouts/batches/{$batch->id}/paid", ['receipt' => 'CBA-1'])->assertSessionHasErrors('receipt');
    $batch = ($this->pay)();
    ($this->arrive)($batch);
    expect(($this->sums)($user))->toMatchArray(['ready' => 5000, 'paid' => 5000]);
});

it('never lets a person say that their own money is paid', function (): void {
    app(Ledger::class)->stand('correction:cat', [new Balance(Account::Ready, 9000, $this->cat->id), new Balance(Account::Sre, -9000)], 'correction', 'Test');
    $this->actingAs($this->cat)->post('/payout/details', [...$this->form, 'number' => '99999999']);
    Profile::query()->update(['bank_at' => now()->subDays(10), 'status' => 'ok']);
    $this->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    $batch = ($this->pay)();
    $this->actingAs($this->cat)->post("/admin/payouts/batches/{$batch->id}/paid", ['receipt' => 'CBA-1'])->assertSessionHasErrors('receipt');
    $this->post('/admin/payouts/'.Withdrawal::query()->sole()->id.'/returned', ['reason' => 'Give it back'])->assertSessionHasErrors('reason');
    expect(Withdrawal::query()->sole()->status)->toBe('sent');
});

it('pays through Stripe, and says it is in the bank only when Stripe says so', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout/way', ['way' => 'stripe'])->assertSessionHasErrors('way');
    ($this->withStripe)($user);
    $this->actingAs($user)->get('/payout')->assertInertia(fn ($page) => $page->where('way', 'stripe')->where('stripe.isReady', true));
    $this->post('/payout', ['amount' => 6000])->assertSessionHasNoErrors();
    $batch = ($this->pay)();
    expect([$batch->way, $batch->status])->toBe(['stripe', 'sent'])->and($this->bank->payouts['po_1'])->toMatchArray(['as' => 'acct_1', 'amount' => 6000]);
    $this->post("/admin/payouts/batches/{$batch->id}/paid", ['receipt' => 'CBA-1'])->assertSessionHasErrors('receipt');
    $this->get("/admin/payouts/batches/{$batch->id}/file")->assertNotFound();
    $this->artisan('payouts:follow');
    expect(($this->sums)($user))->toMatchArray(['leaving' => 6000, 'paid' => 0]);
    $this->bank->payouts['po_1']['status'] = 'paid';
    $this->artisan('payouts:follow');
    expect(($this->sums)($user))->toMatchArray(['ready' => 4000, 'leaving' => 0, 'paid' => 6000])->and($batch->refresh()->status)->toBe('done');
    // Days later the bank of the member sends it back.
    $this->travel(2)->days();
    $this->bank->payouts['po_1']['status'] = 'failed';
    $this->artisan('payouts:follow --late');
    $this->artisan('payouts:follow --late');
    expect(($this->sums)($user))->toMatchArray(['ready' => 10000, 'paid' => 0])->and($this->bank->money)->toBe(1_000_000)->and($this->bank->transfers['tr_1']['reversed'])->toBeTrue()->and(app(Books::class)->prove()['problems'])->toBe([]);
});

it('never pays twice through Stripe when the line goes dead', function (string $step): void {
    $users = [($this->member)(10000), ($this->member)(10000, ['number' => '55555555'])];
    foreach ($users as $user) {
        ($this->withStripe)($user);
        $this->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    }
    Queue::fake([SendBatch::class]);
    $batch = ($this->pay)();
    $this->bank->break = $step;
    $run = fn () => app()->call([new SendBatch($batch->id), 'handle']);
    expect($run)->toThrow(ConnectionException::class);
    // Stripe forgets the words after a day. We still find what is there.
    $this->bank->once = [];
    $run();
    $run();
    expect($batch->refresh()->status)->toBe('sent')->and($this->bank->transfers)->toHaveCount(2)->and($this->bank->payouts)->toHaveCount(2)->and($this->bank->money)->toBe(990_000);
})->with(['transfers', 'payouts']);

it('waits when the Stripe account of SRE is empty, and goes on after money came', function (): void {
    $user = ($this->member)(10000);
    ($this->withStripe)($user);
    $this->post('/payout', ['amount' => 5000]);
    $this->bank->money = 100;
    $batch = ($this->pay)();
    expect($batch->status)->toBe('stuck')->and($batch->problem)->toContain('not enough money in the Stripe account of SRE')->and(($this->sums)($user)['leaving'])->toBe(5000);
    $this->bank->money = 1_000_000;
    $this->post("/admin/payouts/batches/{$batch->id}/again")->assertSessionHasNoErrors();
    expect($batch->refresh()->status)->toBe('sent');
    $this->post("/admin/payouts/batches/{$batch->id}/stop", ['reason' => 'Too late now'])->assertSessionHasErrors('reason');
});

it('takes back a Stripe payment that never went, and never one that did', function (): void {
    $user = ($this->member)(10000);
    ($this->withStripe)($user);
    $this->post('/payout', ['amount' => 5000]);
    $this->bank->money = 0;
    $batch = ($this->pay)();
    $this->post("/admin/payouts/batches/{$batch->id}/stop", ['reason' => 'Pay it by bank'])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->sole()->status)->toBe('asked');
    $this->bank->money = 1_000_000;
    $batch = ($this->pay)();
    $batch->update(['status' => 'stuck']);
    Withdrawal::query()->update(['status' => 'sending']);
    $this->post("/admin/payouts/batches/{$batch->id}/stop", ['reason' => 'Pay it by bank'])->assertSessionHasErrors('reason');
});

it('pays the others when one member has a problem at Stripe', function (): void {
    [$one, $two] = [($this->member)(10000), ($this->member)(10000, ['number' => '55555555'])];
    foreach ([$one, $two] as $user) {
        ($this->withStripe)($user);
        $this->post('/payout', ['amount' => 5000]);
    }
    $this->bank->noBank = ['acct_1'];
    $batch = ($this->pay)();
    expect(($this->sums)($one))->toMatchArray(['ready' => 10000, 'leaving' => 0])->and(($this->sums)($two)['leaving'])->toBe(5000)->and($this->bank->money)->toBe(995_000)->and($batch->status)->toBe('sent');
});

it('knows who is not finished at Stripe, and pays them by bank', function (): void {
    $user = ($this->member)(10000);
    $this->bank->ready = false;
    ($this->withStripe)($user);
    Profile::query()->update(['stripe_at' => null]);
    $this->get('/payout')->assertInertia(fn ($page) => $page->where('way', 'bank')->where('stripe.isReady', false)->where('stripe.note', 'Stripe needs a little more from you.'));
    $this->post('/payout', ['amount' => 5000]);
    expect(Withdrawal::query()->sole()->way)->toBe('bank');
    // Later our own Stripe account changes to the Australian one, which does not know the old accounts.
    $this->bank->accounts = [];
    $this->bank->ready = true;
    $this->travel(1)->minutes();
    $this->post('/payout/stripe')->assertRedirect('https://connect.stripe.com/setup/x');
    expect($this->bank->accounts)->toHaveCount(1);
});

it('does not mix the two ways, and never sends real money from a test server', function (): void {
    [$one, $two] = [($this->member)(10000), ($this->member)(10000, ['number' => '55555555'])];
    ($this->withStripe)($one);
    $this->post('/payout', ['amount' => 5000]);
    $this->actingAs($two)->post('/payout', ['amount' => 5000]);
    $this->actingAs($this->ann)->post('/admin/payouts/prepare', ['ids' => Withdrawal::query()->pluck('id')->all()])->assertSessionHasErrors('ids');
    $this->keys['stripe'] = ['secret_key' => 'sk_live_1'];
    $this->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->where('way', 'stripe')->sole()->id]])->assertSessionHasNoErrors();
    $this->actingAs($this->bob)->post('/admin/payouts/batches/'.Batch::query()->sole()->id.'/agree')->assertSessionHasErrors('amount');
});

it('makes a tax invoice for a member with GST, and can pay GST on top', function (): void {
    app(Settings::class)->set('payouts.gst-on-top', true, 'test');
    $this->bank->register = [...$this->bank->register, 'Gst' => '2020-01-01'];
    $user = ($this->member)(11000, ['tax' => 'abn', 'abn' => '51824753556']);
    expect(Profile::query()->sole()->signed_words)->toContain('makes the tax invoices');
    $this->actingAs($user)->post('/payout', ['amount' => 10000])->assertSessionHasNoErrors();
    ($this->arrive)(($this->pay)());
    $paper = TaxPaper::query()->sole();
    expect([$paper->kind, $paper->gross, $paper->gst, $paper->net])->toBe(['invoice', 10000, 1000, 11000])->and(($this->sums)($user))->toMatchArray(['ready' => 1000, 'paid' => 11000, 'gst' => -1000])->and(app(Books::class)->prove()['problems'])->toBe([]);
    expect(view('paper.payout', ['paper' => $paper, 'logo' => null])->render())->toContain('Recipient created tax invoice', 'Sample SRE Pty Ltd', '51824753556', '$100.00', '$10.00', '$110.00', 'payable by the supplier');
    $csv = $this->actingAs($this->ann)->get('/admin/payouts/table/2026')->assertOk()->streamedContent();
    expect($csv)->toContain('SRE-R000001', 'Tax invoice', '100,10');
});

it('asks the register again before it pays', function (): void {
    $user = ($this->member)(10000, ['tax' => 'abn', 'abn' => '51824753556']);
    $this->actingAs($user)->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    $this->travel(1)->days();
    $this->bank->register['AbnStatus'] = 'Cancelled';
    $this->actingAs($this->ann)->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->sole()->id]])->assertSessionHasErrors('ids');
    expect(($this->sums)($user)['ready'])->toBe(10000)->and(Profile::query()->sole()->status)->toBe('refused');
});

it('makes a new bank account wait, tells the member, and hides the number', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout/details', [...$this->form, 'number' => '77777777'])->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->subject === 'Your bank account was changed');
    $this->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    $this->actingAs($this->ann)->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->sole()->id]])->assertSessionHasErrors('ids');
    $this->travel(4)->days();
    $this->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->sole()->id]])->assertSessionHasNoErrors();
    expect(json_encode([DB::table('tax_profiles')->get(), DB::table('withdrawals')->get()]))->not->toContain('77777777')->not->toContain('Bay Road');
    expect($this->actingAs($user)->get('/payout')->getContent())->not->toContain('77777777');
    // An address can change without typing the account again. Not while a payment is on its way.
    $this->post('/payout/details', [...$this->form, 'holder' => null, 'bsb' => null, 'number' => null])->assertSessionHasErrors('kind');
});

it('lets a person look when something does not fit', function (): void {
    ($this->member)(10000);
    $user = User::factory()->create(['name' => 'Olive Hart']);
    $this->actingAs($user)->post('/payout/details', [...$this->form, 'name' => 'Olive Hart', 'signed' => 'Olive Hart'])->assertSessionHasNoErrors();
    $profile = Profile::query()->where('user_id', $user->id)->sole();
    expect($profile->status)->toBe('waiting')->and($profile->doubts)->toHaveCount(2);
    $this->actingAs($this->ann)->get('/admin/work')->assertOk();
    $this->get("/admin/payouts/people/{$profile->id}")->assertOk()->assertInertia(fn ($page) => $page->where('person.bank.number', '12345678'));
    $this->post("/admin/payouts/people/{$profile->id}", ['ok' => false])->assertSessionHasErrors('reason');
    $this->post("/admin/payouts/people/{$profile->id}", ['ok' => false, 'reason' => 'Use your own account'])->assertSessionHasNoErrors();
    expect($profile->refresh()->status)->toBe('refused');
    $this->actingAs($user)->get('/admin/payouts')->assertNotFound();
});

it('sends nothing until the accountant, the switch and a way to pay are ready', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout', ['amount' => 5000]);
    app(Settings::class)->set('payouts.accountant', '', 'test');
    app(Features::class)->change('payouts.send', Audience::Off, 'test');
    $this->keys = [];
    $this->actingAs($this->ann)->get('/admin/payouts')->assertInertia(fn ($page) => $page->has('missing', 3));
    $this->post('/admin/payouts/prepare', ['ids' => [Withdrawal::query()->sole()->id]]);
    $this->actingAs($this->bob)->post('/admin/payouts/batches/'.Batch::query()->sole()->id.'/agree')->assertSessionHasErrors('amount');
    $this->post('/admin/payouts/batches/'.Batch::query()->sole()->id.'/back', ['reason' => 'Not ready yet'])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->sole()->status)->toBe('asked');
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->post('/account/close', ['sure' => true])->assertSessionHasErrors('sure');
});

it('knows when two names are the same person', function (string $one, string $other, bool $same): void {
    expect(Registry::alike($one, $other))->toBe($same);
})->with([['Daniel Price', 'PRICE, DANIEL JOHN', true], ['Daniel Price', 'D Price', true], ['Daniel Price', 'Olive Price', false], ['Bay Pty Ltd', 'THE BAY LIMITED', true], ['Daniel Price', '', false]]);

it('answers questions about money for the one who asks', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout', ['amount' => 5000]);
    $asker = new Asker($user, app(CurrentRole::class)->get());
    expect(app(PayoutAnswers::class)->look('When do I get my money?', $asker)?->text)->toContain('$50', 'Waits for payment')->and(app(PayoutAnswers::class)->look('Why do you need my ABN?', $asker)?->text)->toContain('47%')->and(app(PayoutAnswers::class)->look('Homes in Lara', $asker))->toBeNull();
});

it('keeps a signature by hand encrypted, and asks who it is before each change', function (): void {
    $user = User::factory()->create(['name' => 'Daniel Price']);
    $this->actingAs($user)->withSession([EnsureRecentSignIn::SESSION => now()->getTimestamp()]);
    $this->post('/payout/details', [...$this->form, 'drawn' => '<script>'])->assertSessionHasErrors('drawn');
    $this->post('/payout/details', [...$this->form, 'drawn' => 'M10 20 L30 40'])->assertSessionHasNoErrors()->assertSessionMissing(EnsureRecentSignIn::SESSION);

    expect(Profile::query()->sole()->signed_drawing)->toBe('M10 20 L30 40')
        ->and(DB::table('tax_profiles')->value('signed_drawing'))->not->toContain('M10');
});

it('pays a new bank account sooner after a call, and never lets someone skip the wait for themselves', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout/details', [...$this->form, 'number' => '77777777'])->assertSessionHasNoErrors();
    $this->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    $one = Withdrawal::query()->sole();
    $this->post("/admin/payouts/{$one->id}/now", ['reason' => 'It is me'])->assertNotFound();
    $this->actingAs($this->ann)->post("/admin/payouts/{$one->id}/now", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/admin/payouts/{$one->id}/now", ['reason' => 'I called him on his mobile'])->assertSessionHasNoErrors();
    $this->post('/admin/payouts/prepare', ['ids' => [$one->id]])->assertSessionHasNoErrors();
    $one->update(['status' => 'asked', 'user_id' => $this->ann->id, 'from_at' => now()->addDay()]);
    $this->post("/admin/payouts/{$one->id}/now", ['reason' => 'My own money'])->assertSessionHasErrors();
});

it('keeps the page with the bank details when their own form comes back with a mistake', function (): void {
    $user = User::factory()->create(['name' => 'Daniel Price']);
    $this->withMiddleware(EnsureRecentSignIn::class)->actingAs($user)->withSession([EnsureRecentSignIn::SESSION => now()->getTimestamp()])->get('/payout/details')->assertOk();
    $this->travel(10)->minutes();
    // Ten minutes later a fresh visit asks again. A mistake in the form does not.
    $this->get('/payout/details')->assertRedirect('/account/confirm');
    $this->from('/payout/details')->followingRedirects()->post('/payout/details', [...$this->form, 'bsb' => '1'])->assertOk()->assertInertia(fn ($page) => $page->component('payouts/details'));
    $this->get('/payout/details')->assertRedirect('/account/confirm');
});

it('takes a request while the details are checked, and pays nothing before the yes', function (): void {
    $user = ($this->member)(20_000, ['holder' => 'Somebody Else']);
    $this->post('/payout', ['amount' => 5_000])->assertSessionHasNoErrors();
    $one = Withdrawal::query()->sole();
    $profile = Profile::query()->sole();
    expect($profile->status)->toBe('waiting')->and($one->status)->toBe('asked');
    $this->actingAs($this->ann)->post('/admin/payouts/prepare', ['ids' => [$one->id]])->assertSessionHasErrors('ids');
    expect($this->get('/admin/payouts')->inertiaProps('asked.0.check'))->toBe($profile->id);

    // Yes: it goes on. No: the money is in the wallet again, with the reason.
    $this->post("/admin/payouts/people/{$profile->id}", ['ok' => true])->assertSessionHasNoErrors();
    $this->post('/admin/payouts/prepare', ['ids' => [$one->id]])->assertSessionHasNoErrors();
    expect($one->refresh()->status)->toBe('prepared');

    $other = ($this->member)(20_000, ['holder' => 'Somebody Else', 'number' => '8765 4321']);
    $this->post('/payout', ['amount' => 5_000])->assertSessionHasNoErrors();
    $his = Profile::query()->where('user_id', $other->id)->sole();
    $this->actingAs($this->ann)->post("/admin/payouts/people/{$his->id}", ['ok' => false, 'reason' => 'This is not your account.'])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->where('user_id', $other->id)->sole())->status->toBe('failed')->reason->toBe('This is not your account.')->and(($this->sums)($other)['ready'])->toBe(20_000);
    $this->actingAs($other)->post('/payout', ['amount' => 5_000])->assertSessionHasErrors('amount');
});

it('says at once that a bank number cannot be right', function (): void {
    $this->actingAs(User::factory()->create());
    $this->postJson('/payout/details/bank', ['holder' => 'Jack Doyle', 'bsb' => '063-000', 'number' => '1234'])->assertJsonValidationErrors('number');
    $this->postJson('/payout/details/bank', ['holder' => '12', 'bsb' => '111-111', 'number' => '00000000'])->assertJsonValidationErrors(['holder', 'bsb', 'number']);
    $this->postJson('/payout/details/bank', ['holder' => 'Jack Doyle', 'bsb' => '063 000', 'number' => '1234 5678'])->assertOk();
    expect(Profile::query()->count())->toBe(0);
});

it('says that the GST does not fit before a request goes to SRE, and not at the payment', function (): void {
    // Signed without GST. Later the register says something else.
    $user = ($this->member)(10000, ['tax' => 'abn', 'abn' => '51824753556']);
    $this->travel(2)->days();
    $this->bank->register['Gst'] = '2020-01-01';
    $this->actingAs($user)->post('/payout', ['amount' => 5000])->assertSessionHasErrors('amount');
    expect(Withdrawal::query()->exists())->toBeFalse()->and(($this->sums)($user)['ready'])->toBe(10000)->and(Profile::query()->sole()->reason)->toContain('registered for GST');
    // Signed once more, with GST. Now it goes through to the bank file.
    $this->post('/payout/details', [...$this->form, 'tax' => 'abn', 'abn' => '51824753556'])->assertSessionHasNoErrors();
    Profile::query()->update(['bank_at' => now()->subDays(10)]);
    $this->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    expect(Profile::query()->sole()->gst)->toBeTrue()->and(($this->pay)()->status)->toBe('sent');
});

it('tells HQ what Stripe says when a member cannot connect', function (): void {
    $user = ($this->member)(10000);
    $this->keys += ['stripe' => ['secret_key' => 'sk_test_1'], 'stripe-connect' => []];
    $notes = $this->mock(ServiceNotes::class);
    $notes->shouldReceive('write')->once()->withArgs(fn (string $service, string $note): bool => $service === 'stripe-connect' && str_contains($note, 'Stripe says: '));
    $this->bank->closed = true;
    $this->actingAs($user)->post('/payout/stripe')->assertSessionHasErrors(['way' => 'Stripe is not ready yet, and SRE knows it. Your bank transfer works.']);
    expect(Profile::query()->sole()->way)->toBe('bank');
});

it('gives Stripe what the member typed already, and opens without it when Stripe does not take it', function (bool $picky): void {
    $user = ($this->member)(10000);
    $this->keys += ['stripe' => ['secret_key' => 'sk_test_1'], 'stripe-connect' => []];
    $this->bank->picky = $picky;
    $this->bank->told = [];
    $this->actingAs($user)->post('/payout/stripe')->assertSessionHasNoErrors();

    $first = $this->bank->told[0];
    expect($first['business_profile']['mcc'])->toBe('7311')->and($first['individual'] ?? $first['company'])->toHaveKey('address')
        ->and(json_encode($first))->not->toContain('account_number')->and($this->bank->told)->toHaveCount($picky ? 2 : 1)->and($this->bank->accounts)->toHaveCount(1);
})->with([false, true]);
