<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Book;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Payer;
use App\Modules\Billing\Price;
use App\Modules\Billing\Product;
use App\Modules\Billing\Refunds;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Lead;
use App\Modules\Leads\Stage;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Rewards\Credit;
use App\Modules\Rewards\Reward;
use App\Modules\Rewards\RewardRule;
use App\Modules\Rewards\Source;
use App\Modules\Rewards\Terms;
use App\Modules\Rewards\Who;
use App\Modules\Sharing\Contracts\Brought;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use App\Platform\Support\Cents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-05 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::fake(['*' => fn () => Http::response(['id' => 're_'.Str::random(8), 'status' => 'succeeded'])]);
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['rewards.on', 'site.public', 'leads.on', 'module.sharing'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    // These worked examples count without GST. CommissionsTest counts with it, as the site does.
    app(Settings::class)->set('rewards.with-gst', false, 'test');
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
    $this->adds = fn (): bool => Source::query()->get()->every(fn (Source $one): bool => $one->amount === (int) $one->rewards()->where('status', '<>', 'divided')->sum('amount') && $one->back === (int) $one->rewards()->where('status', '<>', 'divided')->sum('back'));
});

it('divides cents so the parts always add up', function (): void {
    expect(Cents::divide(100, ['a' => 1, 'b' => 1, 'c' => 1]))->toBe(['a' => 34, 'b' => 33, 'c' => 33])->and(Cents::divide(0, [3, 4]))->toBe([0, 0])->and(Cents::divide(5, [0, 0]))->toBe([0, 0]);

    foreach (range(1, 200) as $total) {
        expect(array_sum(Cents::divide($total * 37, [8000, 1337, 663])))->toBe($total * 37);
    }
});

it('pays the worked example of the business plan to the cent', function (): void {
    // $330.00 with GST is $300.00. 20% is $60.00, and SRE keeps $240.00.
    ($this->rule)('advert', 'whole', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'months' => 12, 'days' => 14]);
    ($this->pay)(33000);
    $reward = Reward::query()->where('who', Who::Introducer)->sole();
    expect($reward->amount)->toBe(6000)->and($reward->user_id)->toBe($this->ivy->id)->and($reward->status)->toBe('waiting')->and(Reward::query()->where('who', Who::Sre)->sole()->amount)->toBe(24000)->and($reward->why)->toBe(['You introduced Bay Realty.']);
    ($this->later)(13);
    expect($reward->refresh()->status)->toBe('waiting');
    ($this->later)(1);
    expect($reward->refresh()->status)->toBe('ready')->and(DB::table('alerts')->where('user_id', $this->ivy->id)->value('title'))->toBe('You earned $60.00');
    // The first 12 months only.
    $this->travelTo('2028-04-05 10:00');
    ($this->pay)(33000);
    expect(Reward::query()->where('who', Who::Introducer)->latest('id')->first())->user_id->toBeNull()->status->toBe('kept')->and(($this->adds)())->toBeTrue();
});

it('splits a package into its two parts, and pays two steps up', function (): void {
    // 0.12% and 0.08%: the social fee is 40% of what is paid.
    expect((new Price(['rows' => [['upto' => 500000, 'list' => 0.12, 'social' => 0.08]]]))->social(480000))->toBe(4000)->and((new Price(['rows' => [['upto' => 500000, 'amount' => 80000]]]))->social(480000))->toBeNull();
    ($this->rule)('listing', 'fee', ['shares' => ['sre' => 7000, 'introducer' => 2000, 'second' => 1000], 'release' => 'ended']);
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold']);
    ($this->pay)(110001, $this->home, 4000);
    // $1,100.01 with GST is $1,000.01. The parts are $600.01 and $400.00.
    expect(Source::query()->orderBy('id')->pluck('amount')->all())->toBe([60001, 40000])->and(Reward::query()->where('who', Who::Introducer)->sole()->amount)->toBe(12000)->and(Reward::query()->where('who', Who::Second)->sole()->user_id)->toBe($this->gus->id)
        ->and(Reward::query()->where('who', Who::Sharer)->sole()->amount)->toBe(32000)->and($this->home->refresh()->bonus)->toBe(320)->and(($this->adds)())->toBeTrue();
    // One price: the setting says how much of it is social.
    app(Settings::class)->set('rewards.social', 25, 'test');
    ($this->pay)(110000, $this->home);
    expect(Source::query()->latest('id')->first()->amount)->toBe(25000);
});

it('gives the part for sharing to who brought the buyer, and says why', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 14, 'both' => 'first']);
    [$ana, $ben, $cara] = User::factory()->count(3)->create()->all();
    ($this->pay)(110000, $this->home, 5000);
    ($this->visit)($ana, 'dan');
    $this->travel(1)->days();
    ($this->visit)($ben, 'dan');
    ($this->visit)($cara, 'eve');
    ($this->bought)(($this->ask)('dan'));
    ($this->ask)('eve', 'Eve Other');
    // Ana sees the home on its way before anything is divided, with no name and no sum. Who did not share it sees nothing.
    $this->actingAs($ana)->get('/rewards')->assertDontSee('Dan Buyer')->assertInertia(fn ($page) => $page->has('rewards', 0)->has('coming', 1)->where('coming.0.state', 'Waits for the sale')->where('coming.0.steps', ['1 person you brought bought the home']));
    $this->actingAs($this->gus)->get('/rewards')->assertInertia(fn ($page) => $page->has('coming', 0));
    ($this->sold)();
    ($this->later)(13);
    expect(Reward::query()->whereNotNull('user_id')->count())->toBe(0);
    ($this->later)(1);
    $part = Reward::query()->whereNotNull('user_id')->sole();
    expect($part->user_id)->toBe($ana->id)->and($part->amount)->toBe(40000)->and($part->status)->toBe('ready')->and($part->why[0])->toContain('bought the home')->toContain('2 people shared with them. This was the first.')->and($this->home->refresh()->bonus)->toBeNull()->and(($this->adds)())->toBeTrue();
    // The member sees why, and never who the buyer is.
    $this->actingAs($ana)->get('/rewards')->assertOk()->assertDontSee('Dan Buyer')->assertInertia(fn ($page) => $page->where('sums.0.money', 40000)->where('rewards.0.status', 'ready')->has('how', 1));
});

it('has a clear answer when two people shared, and counts work by points', function (string $both, array $points, array $expected): void {
    $share = fn (int $user): array => ['user' => $user, 'title' => 'Home', 'at' => CarbonImmutable::now(), 'own' => false];
    $brought = [new Brought('lead:1', null, 'bought', [$share(1), $share(2)], CarbonImmutable::now()), new Brought('lead:2', null, 'came', [$share(3)], CarbonImmutable::now())];
    $terms = Terms::from(['shares' => ['sharer' => 10000], 'credit' => $points === [] ? 'buyer' : 'work', 'points' => $points, 'both' => $both]);
    expect(Cents::divide(12000, array_map(fn (array $one): int => $one['weight'], Credit::divide($terms, $brought))))->toBe($expected);
})->with([['first', [], [1 => 12000]], ['last', [], [2 => 12000]], ['even', [], [1 => 6000, 2 => 6000]], ['first', ['bought' => 100, 'came' => 20], [1 => 10000, 3 => 2000]], ['even', ['bought' => 100, 'came' => 20], [1 => 5000, 2 => 5000, 3 => 2000]]]);

it('holds what looks wrong, and a person decides', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 0]);
    $ana = User::factory()->create(['name' => 'Ana']);
    ($this->pay)(110000, $this->home, 5000);
    // Ana makes her link in one browser, signs out, opens it there, and buys the home herself in another one.
    $this->actingAs($ana)->withCredentials()->withCookie('sre_visitor', str_pad('ana', 40, 'x'))->postJson('/shares', ['path' => "/property/1-bay-road-geelong-vic-3220-{$this->home->id}", 'title' => '1 Bay Road'])->assertOk();
    ($this->visit)($ana, 'ana');
    expect(DB::table('share_visits')->count())->toBe(0);
    ($this->visit)($ana, 'other');
    ($this->bought)(($this->ask)('other', 'Ana Again', $ana));
    ($this->sold)();
    ($this->later)(1);
    $part = Reward::query()->where('user_id', $ana->id)->sole();
    expect($part->status)->toBe('check')->and($part->flags)->toContain('own')->and(DB::table('alerts')->where('user_id', $ana->id)->count())->toBe(0);
    $admin = staff();
    $this->actingAs($admin)->get('/admin/work')->assertSee('Their own visit or purchase');
    $this->get("/admin/rewards/{$part->id}")->assertOk()->assertInertia(fn ($page) => $page->has('brought', 1)->has('signs'));
    $this->post("/admin/rewards/{$part->id}", ['ok' => false, 'reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/admin/rewards/{$part->id}", ['ok' => false, 'reason' => 'It was her own purchase.'])->assertSessionHasNoErrors();
    expect($part->refresh()->status)->toBe('cancelled')->and($part->decided_by)->toBe($admin->id)->and(DB::table('alerts')->where('user_id', $ana->id)->value('words'))->toBe('It was her own purchase.');
    $this->post("/admin/rewards/{$part->id}", ['ok' => true, 'reason' => 'Again'])->assertNotFound();
});

it('sees one browser with many names, a sudden crowd, a shared browser and a colleague', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 0, 'agency' => true]);
    ($this->rule)('listing', 'fee', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'release' => 'ended', 'days' => 0]);
    app(Settings::class)->set('rewards.hour-people', 5, 'test');
    $ana = User::factory()->create();
    $colleague = User::factory()->create();
    app(People::class)->add($colleague, Role::Agent, $this->agency, 'active');
    $this->owner->forceFill(['introduced_by' => $colleague->id])->save();
    ($this->pay)(110000, $this->home, 5000);

    foreach (range(1, 6) as $one) {
        ($this->visit)($ana, "crowd{$one}");
    }

    ($this->visit)($ana, 'dan');
    $first = ($this->ask)('dan', 'Dan One');
    ($this->ask)('dan', 'Dan Two');
    ($this->ask)('dan', 'Dan Three');
    ($this->bought)($first);
    ($this->sold)();
    ($this->later)(1);
    expect(Reward::query()->where('user_id', $ana->id)->sole()->flags)->toBe(['repeated', 'burst'])->and(Reward::query()->where('user_id', $colleague->id)->sole()->flags)->toBe(['agency']);
    // Two members on one computer.
    DB::table('share_devices')->insert([['user_id' => $this->owner->id, 'visitor' => 'same', 'created_at' => now()], ['user_id' => $this->ivy->id, 'visitor' => 'same', 'created_at' => now()]]);
    $this->owner->forceFill(['introduced_by' => $this->ivy->id])->save();
    ($this->pay)(110000, $this->home, 5000);
    ($this->later)(1);
    expect(Reward::query()->where('user_id', $this->ivy->id)->sole()->flags)->toBe(['device']);
});

it('leaves out the agency of the home, and asks when nobody is marked as the buyer', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 0]);
    ($this->pay)(110000, $this->home, 5000);
    $ana = User::factory()->create();
    ($this->visit)($this->owner, 'dan');
    ($this->visit)($ana, 'dan');
    $lead = ($this->ask)('dan');
    ($this->sold)();
    ($this->later)(1);
    $pot = Reward::query()->where('who', Who::Sharer)->sole();
    expect($pot->status)->toBe('check')->and($pot->flags)->toBe(['buyer']);
    $this->actingAs(staff())->post("/admin/rewards/{$pot->id}/buyer", ['person' => "lead:{$lead->id}", 'reason' => 'The agent called us.'])->assertSessionHasNoErrors();
    $this->post("/admin/rewards/{$pot->id}", ['ok' => true, 'reason' => 'The agent called us.'])->assertSessionHasNoErrors();
    // The owner was first, but people of the selling agency do not earn as sharers with this rule.
    expect($pot->refresh()->status)->toBe('divided')->and(Reward::query()->whereNotNull('user_id')->sole()->user_id)->toBe($ana->id);
});

it('takes a refund back from everyone, and gives it back when the refund fails', function (): void {
    ($this->rule)('advert', 'whole', ['shares' => ['sre' => 6667, 'introducer' => 2000, 'second' => 1333], 'days' => 0]);
    $bill = ($this->pay)(33000);
    ($this->later)(1);
    $ivy = Reward::query()->where('user_id', $this->ivy->id)->sole();
    expect($ivy->status)->toBe('ready');
    $part = app(Refunds::class)->give($bill, 11000, 'Sorry', null);
    expect($ivy->refresh()->left())->toBe(4000)->and($ivy->status)->toBe('ready')->and(($this->adds)())->toBeTrue();
    $rest = app(Refunds::class)->give($bill->refresh(), 22000, 'All of it', null);
    expect($ivy->refresh()->status)->toBe('cancelled')->and($ivy->left())->toBe(0)->and((int) Reward::query()->sum(DB::raw('amount - back')))->toBe(0);
    $rest->update(['status' => 'waiting']);
    app(Refunds::class)->done($rest, 'failed', 'closed card');
    expect($ivy->refresh()->status)->toBe('ready')->and($ivy->left())->toBe(4000)->and(($this->adds)())->toBeTrue()->and($part->amount)->toBe(11000);
});

it('holds a disputed payment until the bank decides', function (): void {
    ($this->rule)('advert', 'whole', ['shares' => ['sre' => 8000, 'introducer' => 2000], 'days' => 0]);
    $bill = ($this->pay)(33000);
    ($this->later)(1);
    $news = function (string $type, array $about): void {
        $body = (string) json_encode(['id' => 'evt_'.Str::random(8), 'type' => $type, 'data' => ['object' => $about]]);
        $time = now()->getTimestamp();
        $this->call('POST', '/stripe/news', server: ['HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", 'whsec_1'), 'CONTENT_TYPE' => 'application/json'], content: $body)->assertOk();
    };
    $news('charge.dispute.created', ['payment_intent' => $bill->intent]);
    $reward = Reward::query()->where('user_id', $this->ivy->id)->sole();
    expect($reward->status)->toBe('check')->and($reward->flags)->toBe(['disputed']);
    $news('charge.dispute.closed', ['payment_intent' => $bill->intent, 'status' => 'won']);
    ($this->later)(1);
    expect($reward->refresh()->status)->toBe('ready')->and($bill->refresh()->problem)->toBeNull();
});

it('keeps the old rule for what was earned, and lets a new version start only after a try, advice and a second person', function (): void {
    $admin = staff();
    $form = ['name' => 'Adverts', 'kind' => 'advert', 'part' => 'whole', 'shares' => ['sre' => 80, 'introducer' => 20], 'months' => 12, 'release' => 'paid', 'days' => 14, 'credit' => 'buyer', 'both' => 'first', 'agency' => false, 'check' => 'none', 'wait' => 365];
    $this->actingAs($admin)->post('/admin/rewards/rules', [...$form, 'shares' => ['sre' => 80, 'introducer' => 19.5]])->assertSessionHasErrors(['shares' => 'The parts add up to 99.5%. They must be 100%.']);
    $this->post('/admin/rewards/rules', [...$form, 'shares' => ['sre' => 50, 'sharer' => 50]])->assertSessionHasErrors('shares');
    $this->post('/admin/rewards/rules', [...$form, 'kind' => 'listing', 'part' => 'social', 'shares' => ['sre' => 50, 'sharer' => 50]])->assertSessionHasErrors('release');
    $this->post('/admin/rewards/rules', $form)->assertSessionHasNoErrors();
    $rule = RewardRule::query()->sole();
    $this->post("/admin/rewards/rules/{$rule->id}/live", ['reason' => 'Agreed'])->assertSessionHasErrors(['reason' => 'Try it on past payments first.']);
    $this->get("/admin/rewards/rules/{$rule->id}?days=90")->assertOk()->assertInertia(fn ($page) => $page->where('result.payments', 0));
    app(Settings::class)->set('rewards.advice', '', 'test');
    $this->post("/admin/rewards/rules/{$rule->id}/live", ['reason' => 'Agreed'])->assertSessionHasErrors('reason');
    app(Settings::class)->set('rewards.advice', 'Sample Lawyers, 1 April 2027', 'test');
    // With two people at SRE, the second one starts it.
    app(Features::class)->change('control.second-person', Audience::Everyone, 'test');
    $second = staff();
    $this->post("/admin/rewards/rules/{$rule->id}/live", ['reason' => 'Agreed with Wes'])->assertSessionHasNoErrors();
    expect($rule->refresh()->status)->toBe('draft');
    $change = DB::table('sensitive_changes')->value('id');
    $this->actingAs($second)->post("/admin/changes/{$change}", ['ok' => true, 'answer' => ''])->assertSessionHasNoErrors();
    expect($rule->refresh()->status)->toBe('live')->and($rule->approved_by)->not->toBeNull();
    app(Features::class)->change('control.second-person', Audience::Off, 'test');
    ($this->pay)(33000);
    // Another rule may not divide the same money.
    $this->actingAs($admin)->post('/admin/rewards/rules', [...$form, 'name' => 'Double'])->assertSessionHasNoErrors();
    $double = RewardRule::query()->latest('id')->first();
    $this->get("/admin/rewards/rules/{$double->id}?days=90")->assertInertia(fn ($page) => $page->where('result.payments', 1)->where('result.people', 6000)->where('result.sre', 24000));
    $this->post("/admin/rewards/rules/{$double->id}/live", ['reason' => 'Agreed'])->assertSessionHasErrors(['reason' => '“Adverts” already divides this money. Stop it first.']);
    // A change is a new version. The live one is never touched.
    $this->put("/admin/rewards/rules/{$rule->id}", [...$form, 'shares' => ['sre' => 90, 'introducer' => 10]])->assertSessionHasNoErrors();
    $next = RewardRule::query()->where(['series' => $rule->id, 'version' => 2])->sole();
    expect($rule->refresh()->terms['shares'])->toBe(['sre' => 8000, 'introducer' => 2000])->and($next->status)->toBe('draft')->and($next->tried_at)->toBeNull();
    $this->get("/admin/rewards/rules/{$next->id}?days=30");
    $this->post("/admin/rewards/rules/{$next->id}/live", ['reason' => 'Lower'])->assertSessionHasNoErrors();
    ($this->pay)(33000);
    expect($rule->refresh()->status)->toBe('ended')->and(Reward::query()->where('who', Who::Introducer)->orderBy('id')->pluck('amount')->all())->toBe([6000, 3000]);
});

it('shows a live example that is worked out by the same code', function (): void {
    $form = ['name' => 'Social', 'kind' => 'listing', 'part' => 'social', 'shares' => ['sre' => 20, 'sharer' => 80], 'release' => 'sold', 'days' => 14, 'credit' => 'buyer', 'both' => 'even', 'agency' => false, 'check' => 'all', 'wait' => 365, 'paid' => 800];
    $answer = $this->actingAs(staff())->postJson('/admin/rewards/rules/example', $form)->assertOk();
    // $800 with GST is $727.27. Half of it is $363.64, and 80% of that is $290.91.
    $answer->assertJson(['net' => 72727, 'base' => 36364, 'lines' => [['cents' => 7273], ['cents' => 29091]], 'sharers' => [['name' => 'Ana', 'cents' => 14546], ['name' => 'Ben', 'cents' => 14545]]]);
    $this->actingAs($this->ivy)->postJson('/admin/rewards/rules/example', $form)->assertNotFound();
    $this->actingAs(staff())->post('/admin/rewards/rules/starters')->assertSessionHasNoErrors();
    expect(RewardRule::query()->count())->toBe(4)->and(RewardRule::query()->where('status', 'live')->count())->toBe(0);
    $this->get('/admin/rewards/rules')->assertOk()->assertSee('Nobody has approved them');
    $this->get('/admin/rewards')->assertOk();
});

it('counts nothing while it is off, and loses nothing when the home does not sell', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'wait' => 60]);
    app(Features::class)->change('rewards.on', Audience::Off, 'test');
    ($this->pay)(110000, $this->home, 5000);
    expect(Source::query()->count())->toBe(0);
    $this->actingAs($this->ivy)->get('/rewards')->assertNotFound();
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    ($this->pay)(110000, $this->home, 5000);
    app(Listings::class)->save($this->home->refresh(), ['status' => Status::Withdrawn], null);
    ($this->later)(50);
    expect(Reward::query()->where('who', Who::Sharer)->sole()->status)->toBe('waiting');
    ($this->later)(11);
    expect(Reward::query()->where('who', Who::Sharer)->sole()->status)->toBe('kept')->and(($this->adds)())->toBeTrue();
});

it('pays only in the states that the rule names', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'states' => ['VIC', 'QLD']]);
    ($this->pay)(110000, $this->home, 5000);
    expect(Source::query()->count())->toBe(1)->and(RewardRule::query()->sole()->read()->words('listing', 'social'))->toContain('Only for homes in VIC and QLD.');
    $this->home->update(['state' => 'NSW', 'suburb' => 'Albury', 'postcode' => '2640']);
    ($this->pay)(110000, $this->home, 5000);
    expect(Source::query()->count())->toBe(1);
});

it('shows each link from opened to earned, and the sum is the wallet to the cent', function (): void {
    ($this->rule)('listing', 'social', ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 0]);
    ($this->rule)('listing', 'fee', ['shares' => ['sre' => 8000, 'introducer' => 1500, 'second' => 500], 'release' => 'ended', 'days' => 0]);
    app(Features::class)->change('wallet.on', Audience::Everyone, 'test');
    $ana = User::factory()->create(['name' => 'Ana']);
    // The owner of the agency joined with a link of Ana.
    $front = $this->actingAs($ana)->postJson('/shares', ['path' => '/', 'title' => 'Social Real Estate'])->json('link');
    $this->owner->forceFill(['introduced_by' => $ana->id])->save();
    DB::table('share_joins')->insert(['user_id' => $this->owner->id, 'link_id' => DB::table('share_links')->where('path', '/')->value('id'), 'created_at' => now()]);
    ($this->visit)($ana, 'dan');
    ($this->pay)(110033, $this->home, 4970);
    $rows = fn () => collect($this->actingAs($ana)->get('/shares')->assertOk()->inertiaProps('rows'));
    $ledger = app(Ledger::class);
    expect($rows()->sum('pending'))->toBe($ledger->of($ana->id)['pending'])->toBeGreaterThan(0)->and($rows()->firstWhere('link', $front))->toMatchArray(['joined' => 1, 'earned' => 0]);

    ($this->bought)(($this->ask)('dan'));
    ($this->sold)();
    ($this->later)(1);
    $home = $rows()->firstWhere('path', "/property/1-bay-road-geelong-vic-3220-{$this->home->id}");
    expect($home['steps'])->toBe(['asked' => 1, 'booked' => 0, 'came' => 0, 'bought' => 1])->and($home['people'])->toBe(1)->and($home['events'][0])->toContain('You shared Extended Sale')
        ->and($rows()->sum('earned'))->toBe($ledger->earned($ana->id))->toBeGreaterThan($home['earned'])->and($rows()->sum('pending'))->toBe(0);

    // A correction is in the wallet and in no link, so it has its own line.
    $ledger->stand('fix:1', [new Balance(Account::Ready, 777, $ana->id, 'Put right'), new Balance(Account::Sre, -777)], 'fix', 'Put right');
    $page = $this->actingAs($ana)->get('/shares');
    expect(collect($page->inertiaProps('rows'))->sum('earned'))->toBe($page->inertiaProps('earned'))->toBe($ledger->earned($ana->id))->and(collect($page->inertiaProps('rows'))->firstWhere('title', 'Corrections and other entries in my wallet')['earned'])->toBe(777);
    $table = $this->get('/shares/table')->assertOk()->streamedContent();
    expect($table)->toContain('Page,Link,For')->toContain('1 Bay Road')->toContain('7.77');
    // Ivy sees nothing of it.
    expect(collect($this->actingAs($this->ivy)->get('/shares')->inertiaProps('rows'))->whereNotNull('id'))->toBeEmpty();
});
