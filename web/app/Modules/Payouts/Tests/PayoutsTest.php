<?php

declare(strict_types=1);

namespace App\Modules\Payouts\Tests;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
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
    // A small Airwallex: it keeps what it gets, and refuses the same number twice, as the real one does.
    $this->bank = (object) ['batches' => [], 'items' => [], 'transfers' => [], 'bad' => [], 'break' => null, 'made' => 0, 'calls' => [], 'register' => ['Abn' => '51824753556', 'AbnStatus' => 'Active', 'EntityName' => 'PRICE, DANIEL', 'EntityTypeName' => 'Individual/Sole Trader', 'Gst' => '']];
    Http::preventStrayRequests();
    Http::fake(['abr.business.gov.au/*' => fn () => Http::response('callback('.json_encode($this->bank->register).')'), 'api.sandbox.airwallex.com/*' => function (HttpRequest $request) {
        $bank = $this->bank;
        $path = (string) str((string) parse_url($request->url(), PHP_URL_PATH))->after('/api/v1/');
        $bank->calls[] = $path;

        if ($path === 'authentication/login') {
            return Http::response(['token' => 'token-1']);
        }

        $done = function () use ($request, $path, $bank) {
            if ($path === 'batch_transfers') {
                return ['items' => array_values(array_filter($bank->batches, fn (array $one): bool => $one['request_id'] === $request['request_id']))];
            }
            if ($path === 'batch_transfers/create') {
                if (collect($bank->batches)->contains('request_id', $request['request_id'])) {
                    return Http::response(['message' => 'Duplicate request_id'], 400);
                }
                $id = 'b'.++$bank->made;

                return $bank->batches[$id] = ['id' => $id, 'request_id' => $request['request_id'], 'status' => 'DRAFTING'];
            }
            if (str_starts_with($path, 'transfers/')) {
                return ['status' => $bank->transfers[substr($path, 10)]];
            }
            [, $id, $what] = [...explode('/', $path), null];

            if ($what === null) {
                return $bank->batches[$id];
            }
            if ($what === 'add_items') {
                foreach ($request['items'] as $one) {
                    if (isset($bank->items[$one['request_id']])) {
                        return Http::response(['message' => 'Duplicate item'], 400);
                    }
                    $bank->items[$one['request_id']] = ['id' => 'i'.count($bank->items), 'batch' => $id, 'request_id' => $one['request_id'], 'transfer_draft' => $one, 'status' => in_array($one['beneficiary']['bank_details']['account_number'], $bank->bad, true) ? 'VALIDATION_FAILED' : 'VALIDATED'];
                }
            }
            if ($what === 'items') {
                return ['items' => array_values(array_filter($bank->items, fn (array $one): bool => $one['batch'] === $id))];
            }
            if ($what === 'delete_items') {
                $bank->items = array_filter($bank->items, fn (array $one): bool => ! in_array($one['id'], $request['item_ids'], true));
            }
            if ($what === 'delete') {
                unset($bank->batches[$id]);

                return [];
            }
            if ($what === 'submit') {
                $bank->batches[$id]['status'] = 'BOOKED';
                foreach ($bank->items as $key => $one) {
                    $bank->items[$key]['transfer_id'] = "t{$one['id']}";
                    $bank->items[$key]['status'] = 'BOOKED';
                    $bank->transfers["t{$one['id']}"] ??= 'PROCESSING';
                }
            }

            return $bank->batches[$id] ?? [];
        };
        $answer = $done();

        // The step was done, and then the line went dead. This is how money gets paid twice elsewhere.
        if ($bank->break !== null && str_ends_with($path, $bank->break)) {
            $bank->break = null;

            throw new ConnectionException('The line went dead');
        }

        return is_array($answer) ? Http::response($answer) : $answer;
    }]);
    $this->keys = ['airwallex' => ['mode' => 'Demo', 'client_id' => 'c', 'api_key' => 'k'], 'abn-lookup' => ['guid' => 'g']];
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
    expect($batch->refresh()->status)->toBe('prepared')->and($this->bank->calls)->toBe([]);
    // The database refuses it too, whatever the code does.
    expect(fn () => DB::transaction(fn () => $batch->update(['agreed_by' => $this->ann->id])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $batch->refresh()->update(['status' => 'sending'])))->toThrow(QueryException::class);
    $this->actingAs($this->bob)->post("/admin/payouts/batches/{$batch->id}/agree")->assertSessionHasNoErrors();
    expect($batch->refresh()->status)->toBe('sent')->and($this->bank->items)->toHaveCount(1);
    $this->artisan('payouts:follow');
    expect(Withdrawal::query()->sole()->status)->toBe('sent');
    $this->bank->transfers = array_map(fn (): string => 'PAID', $this->bank->transfers);
    $this->artisan('payouts:follow');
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

it('never pays twice when the line goes dead', function (string $step): void {
    $users = [($this->member)(10000), ($this->member)(10000, ['number' => '55555555'])];
    foreach ($users as $user) {
        $this->actingAs($user)->post('/payout', ['amount' => 5000])->assertSessionHasNoErrors();
    }
    Queue::fake([SendBatch::class]);
    $batch = ($this->pay)();
    $this->bank->break = $step;
    $run = fn () => app()->call([new SendBatch($batch->id), 'handle']);
    expect($run)->toThrow(ConnectionException::class);
    $run();
    $run();
    expect($batch->refresh()->status)->toBe('sent')->and($this->bank->batches)->toHaveCount(1)->and($this->bank->items)->toHaveCount(2)
        ->and(array_count_values($this->bank->calls)['batch_transfers/b1/submit'])->toBe(1);
})->with(['create', 'add_items', 'submit']);

it('gives the money back when the bank says no, before and after', function (): void {
    [$good, $wrong] = [($this->member)(10000), ($this->member)(10000, ['number' => '55555555'])];
    foreach ([$good, $wrong] as $user) {
        $this->actingAs($user)->post('/payout', ['amount' => 5000]);
    }
    $this->bank->bad = ['55555555'];
    $batch = ($this->pay)();
    expect(($this->sums)($wrong))->toMatchArray(['ready' => 10000, 'leaving' => 0])->and($batch->status)->toBe('sent')->and($this->bank->items)->toHaveCount(1);
    $this->bank->transfers = array_map(fn (): string => 'PAID', $this->bank->transfers);
    $this->artisan('payouts:follow');
    // Three days later the bank sends it back.
    $this->travel(3)->days();
    $this->bank->transfers = array_map(fn (): string => 'FAILED', $this->bank->transfers);
    $this->artisan('payouts:follow --late');
    $this->artisan('payouts:follow --late');
    expect(($this->sums)($good))->toMatchArray(['ready' => 10000, 'paid' => 0])->and(TaxPaper::query()->orderBy('id')->pluck('kind')->all())->toBe(['note', 'adjustment'])->and((int) TaxPaper::query()->sum('net'))->toBe(0);
    expect(fn () => DB::transaction(fn () => TaxPaper::query()->update(['net' => 1])))->toThrow(QueryException::class);
});

it('stops when Airwallex has something else, and can be taken back', function (): void {
    $user = ($this->member)(10000);
    $this->actingAs($user)->post('/payout', ['amount' => 5000]);
    Queue::fake([SendBatch::class]);
    $batch = ($this->pay)();
    $this->bank->batches['b1'] = ['id' => 'b1', 'request_id' => $batch->request_id, 'status' => 'DRAFTING'];
    $this->bank->items['other'] = ['id' => 'i9', 'batch' => 'b1', 'request_id' => 'other', 'status' => 'VALIDATED', 'transfer_draft' => ['transfer_amount' => 1]];
    app()->call([new SendBatch($batch->id), 'handle']);
    expect($batch->refresh()->status)->toBe('stuck')->and($this->bank->calls)->not->toContain('batch_transfers/b1/submit');
    $this->actingAs($this->bob)->get("/admin/payouts/batches/{$batch->id}")->assertOk();
    $this->post("/admin/payouts/batches/{$batch->id}/stop", ['reason' => 'Look at it again'])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->sole()->status)->toBe('asked')->and($this->bank->batches)->toBe([]);

    $batch = ($this->pay)();
    $this->bank->batches['b9'] = ['id' => 'b9', 'request_id' => $batch->request_id, 'status' => 'BOOKED'];
    $batch->update(['status' => 'stuck', 'outside_id' => 'b9']);
    $this->post("/admin/payouts/batches/{$batch->id}/stop", ['reason' => 'Look at it again'])->assertSessionHasErrors('reason');
});

it('makes a tax invoice for a member with GST, and can pay GST on top', function (): void {
    app(Settings::class)->set('payouts.gst-on-top', true, 'test');
    $this->bank->register = [...$this->bank->register, 'Gst' => '2020-01-01'];
    $user = ($this->member)(11000, ['tax' => 'abn', 'abn' => '51824753556']);
    expect(Profile::query()->sole()->signed_words)->toContain('makes the tax invoices');
    $this->actingAs($user)->post('/payout', ['amount' => 10000])->assertSessionHasNoErrors();
    ($this->pay)();
    $this->bank->transfers = array_map(fn (): string => 'PAID', $this->bank->transfers);
    $this->artisan('payouts:follow');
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

it('sends nothing until the accountant, the switch and Airwallex are ready', function (): void {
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
