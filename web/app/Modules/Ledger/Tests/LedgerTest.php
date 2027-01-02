<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Book;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Payer;
use App\Modules\Billing\Product;
use App\Modules\Billing\Refunds;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Lead;
use App\Modules\Leads\Stage;
use App\Modules\Ledger\Books;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Posting;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Rewards\Reward;
use App\Modules\Rewards\RewardRule;
use App\Modules\Rewards\Source;
use App\Modules\Rewards\Terms;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-05 10:00', 'Australia/Melbourne'));
    Mail::fake();
    // The sums here are without GST, so they are easy to compare.
    app(Settings::class)->set('rewards.with-gst', false, 'test');
    Http::fake(['*' => fn () => Http::response(['id' => 're_'.Str::random(8), 'status' => 'succeeded'])]);
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['rewards.on', 'site.public', 'leads.on', 'module.sharing'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    app(Settings::class)->set('rewards.advice', 'Sample Lawyers, 1 April 2027', 'test');
    $this->ivy = User::factory()->create(['name' => 'Ivy Introducer']);
    $this->gus = User::factory()->create(['name' => 'Gus Above']);
    $this->ivy->forceFill(['introduced_by' => $this->gus->id])->save();
    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->owner->forceFill(['introduced_by' => $this->ivy->id])->save();
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $member = app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $member->id])->save();
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000, 'published_at' => now()]);
    $this->package = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Sale', 'is_on' => true, 'rule' => ['campaign' => 'extended_sale', 'first' => 100]]);
    $this->advert = Product::query()->create(['kind' => Kind::Advert, 'name' => 'Spot 1', 'is_on' => true]);

    $this->rule = function (string $kind, string $part, array $terms): RewardRule {
        $rule = RewardRule::query()->create(['name' => "{$kind} {$part}", 'kind' => $kind, 'part' => $part, 'status' => 'live', 'live_at' => now(), 'terms' => Terms::from([...$terms, 'check' => $terms['check'] ?? 'none'])->toArray()]);
        $rule->update(['series' => $rule->id]);

        return $rule;
    };
    // Money really comes in, through the same door as a Stripe payment.
    $this->pay = function (int $total, ?Listing $home = null, ?int $social = null, ?Payer $payer = null): Bill {
        $payer ??= Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
        $kind = $home === null ? Kind::Advert : Kind::Listing;
        $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => $kind, 'status' => 'cart', 'total' => $total, 'gst' => app(Book::class)->gst($total)]);
        $bill->lines()->create(['product_id' => $home === null ? $this->advert->id : $this->package->id, 'subject_id' => $home->id ?? 7, 'words' => 'Sample', 'amount' => $total, 'full_amount' => $total, 'rule' => ['campaign' => $home === null ? null : 'extended_sale', 'first' => 100, 'social' => $social]]);
        app(Book::class)->settle($bill->id, ['id' => "pi_{$bill->id}", 'amount_received' => $total, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);

        return $bill->refresh();
    };
    // Someone opens a link in their own browser, and then writes to the agent.
    $this->visit = function (User $sharer, string $browser): void {
        $token = Str::random(10);
        $path = "/property/1-bay-road-geelong-vic-3220-{$this->home->id}";
        DB::table('share_links')->insertOrIgnore(['user_id' => $sharer->id, 'path' => $path, 'token' => $token, 'title' => '1 Bay Road', 'created_at' => now()]);
        $token = DB::table('share_links')->where(['user_id' => $sharer->id, 'path' => $path])->value('token');
        $this->app['auth']->forgetGuards();
        $this->withCredentials()->withCookie('sre_visitor', str_pad($browser, 40, 'x'))->get("/s/{$token}", ['User-Agent' => 'Mozilla/5.0 Safari'])->assertRedirect();
    };
    $this->ask = function (string $browser, string $name = 'Dan Buyer', ?User $as = null): Lead {
        $this->app['auth']->forgetGuards();
        $as === null || $this->actingAs($as);
        $words = $this->getJson("/ask/home/{$this->home->id}")->json('agreement');
        $this->withCredentials()->withCookie('sre_visitor', str_pad($browser, 40, 'x'))->postJson("/ask/home/{$this->home->id}", ['name' => $name, 'email' => Str::slug($name).'@example.test', 'message' => 'Is it open?', 'agree' => true, 'agreement' => $words])->assertOk();

        return Lead::query()->latest('id')->firstOrFail();
    };
    $this->bought = function (Lead $lead): void {
        $won = Stage::query()->where(['board' => $lead->board, 'kind' => 'won'])->firstOrFail();
        $this->actingAs($this->owner)->put("/leads/{$lead->id}/stage", ['stage' => $won->id, 'value' => 480000])->assertSessionHasNoErrors();
    };
    $this->sold = fn () => app(Listings::class)->save($this->home->refresh(), ['status' => Status::Sold], null);
    $this->later = function (int $days): void {
        $this->travel($days)->days();
        $this->artisan('rewards:run');
    };
    // What the ledger says must be what the rewards say, for every member and for SRE.
    $this->agrees = function (): void {
        DB::statement('set constraints all immediate');
        $states = ['waiting' => 'pending', 'check' => 'check', 'ready' => 'ready'];
        $wanted = [];

        foreach (Reward::query()->whereNotNull('user_id')->whereIn('status', array_keys($states))->get() as $one) {
            $wanted[$one->user_id][$states[$one->status]] = ($wanted[$one->user_id][$states[$one->status]] ?? 0) + $one->left();
        }

        foreach (User::query()->pluck('id') as $id) {
            expect(array_filter(app(Books::class)->of($id)))->toEqual(array_filter($wanted[$id] ?? []));
        }

        expect((int) DB::table('ledger_lines')->sum('cents'))->toBe(0)->and(-(int) DB::table('ledger_lines')->where('account', 'customers')->sum('cents'))->toBe((int) Source::query()->sum(DB::raw('amount - back')))->and(app(Books::class)->prove()['problems'])->toBe([]);
    };
    $this->adds = fn (): bool => Source::query()->get()->every(fn (Source $one): bool => $one->amount === (int) $one->rewards()->where('status', '<>', 'divided')->sum('amount') && $one->back === (int) $one->rewards()->where('status', '<>', 'divided')->sum('back'));
});

it('keeps the books right through a payment, a sale, a split, refunds and a dispute', function (): void {
    ($this->rule)('listing', 'fee', ['shares' => ['sre' => 7000, 'introducer' => 2000, 'second' => 1000], 'release' => 'ended', 'days' => 0]);
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 0, 'both' => 'even', 'check' => 'over', 'over' => 100]);
    [$ana, $ben] = User::factory()->count(2)->create()->all();
    $bill = ($this->pay)(110001, $this->home, 4000);
    ($this->agrees)();
    ($this->visit)($ana, 'dan');
    ($this->visit)($ben, 'dan');
    ($this->bought)(($this->ask)('dan'));
    ($this->sold)();
    ($this->later)(1);
    ($this->agrees)();
    expect(app(Books::class)->of($this->ivy->id)['ready'])->toBe(12000)->and(app(Books::class)->of($ana->id)['check'])->toBe(16000);
    $this->actingAs(staff())->post('/admin/rewards/'.Reward::query()->where('user_id', $ana->id)->value('id'), ['ok' => true, 'reason' => 'All good.'])->assertSessionHasNoErrors();
    ($this->agrees)();
    $refund = app(Refunds::class)->give($bill, 33333, 'Sorry', null);
    ($this->agrees)();
    $refund->update(['status' => 'waiting']);
    app(Refunds::class)->done($refund, 'failed', 'closed card');
    ($this->agrees)();
    app(Refunds::class)->give($bill->refresh(), $bill->refresh()->total - $bill->refunded, 'All of it', null);
    ($this->agrees)();
    expect((int) DB::table('ledger_lines')->where('account', 'customers')->sum('cents'))->toBe(0)->and(app(Books::class)->of($this->ivy->id)['ready'])->toBe(0);
    // Saying the same thing again writes nothing.
    $count = Posting::query()->count();
    $this->travel(5)->minutes();
    $this->artisan('rewards:run --all');
    expect(Posting::query()->count())->toBe($count);
});

it('never lets anyone change or delete an entry, or write one that does not balance', function (): void {
    ($this->rule)('advert', 'whole', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'days' => 0]);
    ($this->pay)(33000);
    ($this->later)(1);

    foreach (['update ledger_lines set cents = 1', 'delete from ledger_lines', "update ledger_postings set words = 'x'", 'delete from ledger_postings'] as $wrong) {
        expect(fn () => DB::transaction(fn () => DB::statement($wrong)))->toThrow(QueryException::class, 'never changed');
    }

    expect(fn () => DB::transaction(function (): void {
        DB::statement('set constraints all immediate');
        DB::table('ledger_lines')->insert(['posting_id' => Posting::query()->max('id'), 'account' => 'ready', 'user_id' => 1, 'cents' => 5]);
    }))->toThrow(QueryException::class, 'does not balance');
    expect(fn () => app(Books::class)->stand('x:1', [new Balance(Account::Sre, 5)], 'in', 'Wrong'))->toThrow('do not add up');
    $this->artisan('ledger:prove')->assertSuccessful();
    // Someone with the keys of the database goes round the lock. The proof still finds it.
    DB::statement('set constraints all immediate');
    DB::statement('alter table ledger_lines disable trigger ledger_lines_permanent');
    DB::table('ledger_lines')->where('account', 'ready')->update(['cents' => 9000]);
    DB::statement('alter table ledger_lines enable trigger ledger_lines_permanent');
    $this->artisan('ledger:prove')->assertFailed();
    $this->actingAs(staff())->get('/admin')->assertSee('The ledger is not right');
});

it('shows a wallet a member understands, with statements that agree with the ledger', function (): void {
    app(Features::class)->change('wallet.on', Audience::Everyone, 'test');
    ($this->rule)('advert', 'whole', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'days' => 14]);
    $bill = ($this->pay)(33000);
    ($this->later)(14);
    ($this->pay)(16500);
    $this->actingAs($this->ivy)->get('/wallet')->assertOk()->assertInertia(fn ($page) => $page->where('available', 6000)->where('pending', 3000)->where('coming.0.cents', 3000)->where('coming.0.title', 'You introduced Bay Realty, Spot 1')->where('rows.0.title', 'Reward ready')->where('rows.0.left', 6000));
    $this->travelTo(CarbonImmutable::parse('2027-05-10 10:00', 'Australia/Melbourne'));
    app(Refunds::class)->give($bill, 11000, 'Sorry', null);
    $this->artisan('rewards:run');
    $this->get('/wallet/2027-04')->assertInertia(fn ($page) => $page->where('open', 0)->where('close', 6000)->where('isOver', true));
    $this->get('/wallet/2027-05')->assertInertia(fn ($page) => $page->where('open', 6000)->where('close', 7000)->where('sums.Earned', 3000)->where('sums.Taken back', -2000)->where('rows.0.title', 'Taken back, the customer got a refund'));
    // The tax year holds both months.
    $this->get('/wallet')->assertInertia(fn ($page) => $page->where('statements.0.key', '2027'));
    $this->get('/wallet/2027')->assertInertia(fn ($page) => $page->where('label', 'Tax year 2026 to 2027')->where('close', 7000)->has('rows', 3));
    expect($this->get('/wallet/2027/pdf')->assertOk()->getContent())->toStartWith('%PDF');
    expect($this->get('/wallet/2027/table')->assertOk()->streamedContent())->toContain('-20')->toContain('L-0');
    $this->get('/wallet/2027-13')->assertNotFound();
    $this->travelTo(CarbonImmutable::parse('2027-06-01 09:10', 'Australia/Melbourne'));
    $this->artisan('ledger:statements');
    $this->artisan('ledger:statements');
    expect(DB::table('alerts')->where('user_id', $this->ivy->id)->where('title', 'Your statement for May 2027')->count())->toBe(1);
    app(Features::class)->change('wallet.on', Audience::Off, 'test');
    $this->get('/wallet')->assertNotFound();
});

it('lets SRE correct with a new entry, a reason and a second person, and gives the accountant every line', function (): void {
    app(Features::class)->change('control.second-person', Audience::Everyone, 'test');
    [$one, $two] = [staff(), staff()];
    $this->actingAs($one)->post('/admin/ledger/correct', ['email' => $one->email, 'amount' => 5, 'reason' => 'For me please'])->assertSessionHasErrors('email');
    $this->post('/admin/ledger/correct', ['email' => $this->ivy->email, 'amount' => 25.50, 'reason' => 'We lost a share link.'])->assertSessionHasNoErrors();
    expect(Posting::query()->count())->toBe(0);
    $this->actingAs($two)->post('/admin/changes/'.DB::table('sensitive_changes')->value('id'), ['ok' => true, 'answer' => ''])->assertSessionHasNoErrors();
    expect(app(Books::class)->of($this->ivy->id)['ready'])->toBe(2550)->and(Posting::query()->sole()->by)->toBe($one->id);
    $this->get('/admin/ledger')->assertOk()->assertInertia(fn ($page) => $page->where('accounts.5.close', 2550)->where('accounts.1.close', -2550)->has('postings', 1));
    $this->get('/admin/ledger?member='.$this->gus->email)->assertInertia(fn ($page) => $page->has('postings', 0));
    $file = $this->get('/admin/ledger/table?period='.now()->format('Y-m'))->assertOk()->streamedContent();
    expect($file)->toContain('We lost a share link.')->toContain('25.5')->toContain('-25.5')->not->toContain("'-25");
    expect($this->get('/admin/ledger/owed?period='.now()->format('Y-m'))->assertOk()->streamedContent())->toContain($this->ivy->email);
    $this->actingAs($this->ivy)->get('/admin/ledger')->assertNotFound();
});

it('lets a member ask once about a no, and another person looks again', function (): void {
    ($this->rule)('advert', 'whole', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'days' => 0, 'check' => 'all']);
    ($this->pay)(33000);
    ($this->later)(1);
    $reward = Reward::query()->where('user_id', $this->ivy->id)->sole();
    [$one, $two] = [staff(), staff()];
    app(Features::class)->change('control.second-person', Audience::Everyone, 'test');
    $this->actingAs($one)->post("/admin/rewards/{$reward->id}", ['ok' => false, 'reason' => 'You did not introduce them.'])->assertSessionHasNoErrors();
    $this->actingAs($this->gus)->post("/rewards/{$reward->id}/again", ['words' => 'This one is mine, I think.'])->assertNotFound();
    $this->actingAs($this->ivy)->post("/rewards/{$reward->id}/again", ['words' => 'I sent her my link in March.'])->assertSessionHasNoErrors();
    $this->post("/rewards/{$reward->id}/again", ['words' => 'And one more time.'])->assertStatus(409);
    $this->actingAs($one)->get('/admin/work')->assertSee('I sent her my link in March.');
    $this->post("/admin/rewards/{$reward->id}/again", ['ok' => true, 'reason' => 'We found the link.'])->assertForbidden();
    $this->actingAs($two)->post("/admin/rewards/{$reward->id}/again", ['ok' => true, 'reason' => 'We found the link.'])->assertSessionHasNoErrors();
    expect($reward->refresh()->status)->toBe('ready')->and(app(Books::class)->of($this->ivy->id)['ready'])->toBe(6000);
    ($this->agrees)();
});

it('says what a payment to the bank is made of: the oldest money leaves first', function (): void {
    $user = User::factory()->create();
    $books = app(Ledger::class);
    $give = fn (string $topic, int $cents) => $books->stand($topic, [new Balance(Account::Ready, $cents, $user->id, "For {$topic}"), new Balance(Account::Sre, -$cents)], 'in', 'x');
    $pay = fn (int $id, int $cents) => $books->stand("payout:{$id}", $cents === 0 ? [] : [new Balance(Account::Ready, -$cents, $user->id), new Balance(Account::Leaving, $cents, $user->id)], $cents === 0 ? 'returned' : 'out', 'x');
    $made = fn (int $id): array => array_map(fn (array $one): array => [$one['words'], $one['cents']], $books->madeOf($user->id, ["payout:{$id}"])["payout:{$id}"] ?? []);

    $give('a', 1000);
    $give('b', 500);
    $pay(1, 1200);
    $pay(2, 300);
    expect($made(1))->toBe([['For a', 1000], ['For b', 200]])->and($made(2))->toBe([['For b', 300]]);
    // The first one came back. The next payment takes the same money again, and a refund later changes nothing that was paid.
    $pay(1, 0);
    $pay(3, 1100);
    $give('a', 400);
    expect($made(1))->toBe([])->and($made(3))->toBe([['For a', 1000], ['For b', 100]]);
});
