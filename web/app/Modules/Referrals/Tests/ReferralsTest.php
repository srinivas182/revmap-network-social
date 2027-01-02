<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Lead;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Messages\SendText;
use App\Modules\People\Agency;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Modules\Referrals\Bonuses;
use App\Modules\Referrals\Desk;
use App\Modules\Referrals\Details;
use App\Modules\Referrals\Referral;
use App\Modules\Referrals\SellerBonus;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Mail::fake();
    foreach (['module.referrals', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $this->mia = User::factory()->create(['name' => 'Mia Chen']);
    app(Memberships::class)->join($this->mia, Role::Socialiser);
    $boss = User::factory()->create(['name' => 'Olivia Hart']);
    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $boss->id]);
    $this->noah = User::factory()->create(['name' => 'Noah Reid']);
    $member = app(People::class)->add($this->noah, Role::Agent, $this->agency, 'active');
    $this->noah->forceFill(['last_role' => (string) $member->id])->save();
    $this->hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $this->send = fn (array $with = []) => $this->actingAs($this->mia)->post('/refer', ['kind' => 'seller', 'name' => 'Grace Ward', 'phone' => '0400 557 100', 'email' => 'grace@example.test', 'agent' => $this->noah->id, 'street' => '3 Bay Road', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'details' => ['type' => 'residential', 'when' => 'three', 'value' => 900000, 'tenure' => 'owner'], 'agree' => true, 'agreement' => Desk::agreement('Social Real Estate'), ...$with]);
    $this->alerts = fn (User $user): array => DB::table('alerts')->where('user_id', $user->id)->orderBy('id')->pluck('title')->all();
});

it('sends a buyer to the chosen agent, who accepts before seeing a number', function (): void {
    expect($this->actingAs($this->mia)->getJson('/refer/agents?q=noah')->assertOk()->json('0.agreement'))->toBe(Desk::agreement('Noah Reid'));
    $home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '8', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'price' => 900000, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id], $this->noah);
    expect($this->getJson("/refer/homes?agent={$this->noah->id}&kind=buyer")->json('0.id'))->toBe($home->id)->and($this->getJson("/refer/homes?agent={$this->noah->id}&kind=tenant")->json())->toBe([]);
    ($this->send)(['kind' => 'buyer', 'agent' => null, 'suburb' => null])->assertSessionHasErrors('agent');
    ($this->send)(['kind' => 'buyer', 'details' => [], 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasErrors('home_id')->assertSessionDoesntHaveErrors('details.when');
    ($this->send)(['kind' => 'buyer', 'agent' => $this->noah->id, 'home_id' => $home->id, 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasNoErrors();

    $one = Referral::query()->sole();
    expect($one->step)->toBe('offered')->and($one->home_words)->toContain('8 Bay Rd')->and(Lead::query()->count())->toBe(0);
    $waiting = $this->actingAs($this->noah)->getJson('/refer/waiting')->assertOk();
    expect($waiting->json('all.0.name'))->toBe('Grace')->and($waiting->getContent())->toContain('Budget, up to')->not->toContain('Ward')->not->toContain('0400')->not->toContain('3 Bay Road');
    $this->actingAs($this->mia)->put("/refer/{$one->id}/answer", ['yes' => true])->assertNotFound();
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => true]);

    $lead = Lead::query()->sole();
    expect($one->refresh()->only(['step', 'lead_id']))->toBe(['step' => 'working', 'lead_id' => $lead->id])->and($lead->only(['board', 'agent_id', 'name', 'type']))->toBe(['board' => "a:{$this->agency->id}", 'agent_id' => $this->noah->id, 'name' => 'Grace Ward', 'type' => 'buyer'])->and($lead->message)->toContain('$900,000');
    $this->get("/leads/{$lead->id}")->assertOk();
});

it('goes back to the sender when the chosen agent rejects, and only the sender chooses another one', function (): void {
    ($this->send)(['kind' => 'tenant', 'agent' => $this->noah->id, 'agreement' => Desk::agreement('Noah Reid')]);
    $one = Referral::query()->sole();
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => false]);
    expect($one->refresh()->step)->toBe('new')->and($one->agent_id)->toBeNull()->and(($this->alerts)($this->mia))->toBe(['Noah Reid cannot take Grace Ward now']);
    $this->actingAs($this->hq)->get('/admin/referrals?state=rejected')->assertInertia(fn ($page) => $page->where('byStep.new', 1)->has('rows', 1));
    // SRE cannot give it to anybody, also not to the same agent again.
    $ruby = User::factory()->create(['name' => 'Ruby Lane']);
    app(People::class)->add($ruby, Role::Agent, $this->agency, 'active');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $ruby->id])->assertSessionHasErrors('agent');
    $this->get('/admin/work')->assertDontSee('Grace Ward');

    $this->actingAs($this->mia)->get('/refer')->assertInertia(fn ($page) => $page->where('sent.0.state', 'rejected')->where('sent.0.mayChoose', true));
    $this->put("/refer/{$one->id}/agent", ['agent' => $this->noah->id, 'agree' => true, 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasErrors(['agent' => 'Noah Reid said no already. Choose somebody else.']);
    $this->put("/refer/{$one->id}/agent", ['agent' => $ruby->id])->assertSessionHasErrors('agree');
    $this->actingAs($this->noah)->put("/refer/{$one->id}/agent", ['agent' => $ruby->id])->assertNotFound();
    $this->actingAs($this->mia)->put("/refer/{$one->id}/agent", ['agent' => $ruby->id, 'agree' => true, 'agreement' => Desk::agreement('Ruby Lane')])->assertSessionHasNoErrors();
    expect($one->refresh()->only(['step', 'agent_id', 'wish_id']))->toBe(['step' => 'offered', 'agent_id' => $ruby->id, 'wish_id' => $ruby->id])->and($one->agreed)->toContain('Ruby Lane')->and(($this->alerts)($ruby))->toHaveCount(1);
    $this->get('/refer')->assertInertia(fn ($page) => $page->where('sent.0.state', 'pending')->where('sent.0.agent', 'Ruby Lane')->where('sent.0.mayChoose', false));
    // While an agent has it, nobody changes it.
    $this->put("/refer/{$one->id}/agent", ['agent' => $this->noah->id])->assertNotFound();
});

it('keeps a draft for its writer alone', function (): void {
    ($this->send)(['draft' => true, 'name' => ''])->assertSessionHasErrors('name');
    ($this->send)(['draft' => true, 'agree' => false, 'details' => [], 'street' => null])->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    expect($one->step)->toBe('draft');
    $this->get('/refer')->assertInertia(fn ($page) => $page->where('drafts.0.name', 'Grace Ward')->where('sent.0.submitted', false)->where('sent.0.state', 'pending'));
    $this->actingAs($this->hq)->get("/admin/referrals?open={$one->id}")->assertInertia(fn ($page) => $page->has('rows', 0));
    $this->get('/admin/work')->assertDontSee('Grace Ward');
    $this->actingAs($this->noah)->delete("/refer/{$one->id}")->assertNotFound();

    // Finished later: the same one goes out.
    ($this->send)(['id' => $one->id])->assertSessionHasNoErrors();
    expect(Referral::query()->sole()->step)->toBe('new');
    $this->delete("/refer/{$one->id}")->assertNotFound();
});

it('sends a code to the person before anybody hears of them', function (): void {
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'twilio' ? ['sid' => 'x'] : null);
    Queue::fake([SendText::class]);
    ($this->send)(['phone' => '03 5200 0000'])->assertSessionHasErrors('phone');
    ($this->send)()->assertSessionHas('message', 'A code is on its way to the mobile of Grace Ward.');
    $one = Referral::query()->sole();
    $words = '';
    Queue::assertPushed(SendText::class, function (SendText $text) use (&$words): bool {
        $words = $text->words;

        return $text->phone === '+61400557100';
    });
    expect($one->step)->toBe('code')->and($words)->toContain('Give it to Mia');
    $this->actingAs($this->hq)->get('/admin/referrals')->assertInertia(fn ($page) => $page->has('rows', 0));

    $this->actingAs($this->mia)->post("/refer/{$one->id}/code", ['code' => '000000x'])->assertSessionHasErrors('code');
    $this->post("/refer/{$one->id}/code", ['code' => substr($words, 0, 6)])->assertSessionHasNoErrors();
    expect($one->refresh()->step)->toBe('new')->and($one->proved_at)->not->toBeNull();

    // HQ can switch the code off.
    app(Settings::class)->set('referrals.code', false, 'test');
    ($this->send)(['name' => 'Harry Moss', 'phone' => '0400 557 101', 'email' => 'harry@example.test'])->assertSessionHasNoErrors();
    expect(Referral::query()->latest('id')->first()->step)->toBe('new');
});

it('sends a seller to SRE first, then to an agent who says yes', function (): void {
    ($this->send)(['agree' => false])->assertSessionHasErrors('agree');
    ($this->send)(['phone' => null, 'email' => null])->assertSessionHasErrors(['email', 'phone']);
    ($this->send)()->assertSessionHasNoErrors();
    ($this->send)()->assertSessionHasErrors(['name' => 'You sent this person for this property already. You find it in the list below. Another property is fine.']);
    $one = Referral::query()->sole();
    expect($one->step)->toBe('new')->and(Lead::query()->count())->toBe(0);

    $this->actingAs($this->hq)->get('/admin/referrals')->assertOk()->assertInertia(fn ($page) => $page->where('byStep.new', 1)->where('rows.0.name', 'Grace Ward'));
    $this->get('/admin/work')->assertSee('Grace Ward');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->noah->id])->assertSessionHasNoErrors();

    // Before a yes: a first name and a suburb, no more.
    $page = $this->actingAs($this->noah)->get('/refer')->assertOk();
    expect($page->inertiaProps('mine.0.name'))->toBe('Grace')->and(json_encode($page->inertiaProps('mine')))->not->toContain('Ward')->not->toContain('0400');
    $this->put("/refer/{$one->id}/answer", ['yes' => false]);
    expect($one->refresh()->step)->toBe('new')->and($one->agent_id)->toBeNull();

    // Another agent of the member's choice. SRE passes it on, whoever else is named in the request.
    $ruby = User::factory()->create(['name' => 'Ruby Lane']);
    app(People::class)->add($ruby, Role::Agent, $this->agency, 'active');
    $this->actingAs($this->mia)->put("/refer/{$one->id}/agent", ['agent' => $ruby->id])->assertSessionHasNoErrors();
    expect($one->refresh()->step)->toBe('new');
    $this->get('/refer')->assertInertia(fn ($page) => $page->where('sent.0.state', 'pending'));
    $this->actingAs($this->hq)->get('/admin/work')->assertSee('Submit it to Ruby Lane');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->noah->id])->assertSessionHasNoErrors();
    expect($one->refresh()->agent_id)->toBe($ruby->id);
    $this->put("/admin/referrals/{$one->id}/offer")->assertNotFound();
    $this->actingAs($this->mia)->put("/refer/{$one->id}/answer", ['yes' => true])->assertNotFound();
    $this->actingAs($ruby)->put("/refer/{$one->id}/answer", ['yes' => true])->assertSessionHas('message', 'Accepted. Call Grace Ward soon: the number is here now.');
    expect(Lead::query()->count())->toBe(1)->and($one->refresh()->step)->toBe('working')->and(($this->alerts)($this->mia))->toBe(['Noah Reid cannot take Grace Ward now', 'Grace Ward has an agent now']);
});

it('follows the home until it is sold, and opens again when the sale falls through', function (): void {
    ($this->send)();
    $one = Referral::query()->sole();
    app(Desk::class)->offer($one, $this->noah->id, $this->hq);
    app(Desk::class)->answer($one, $this->noah, true);
    $home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'price' => 900000, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id, 'headline' => 'A', 'description' => 'B', 'beds' => 3, 'baths' => 1], $this->noah);
    $theirs = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'status' => 'active', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'agent_id' => $this->mia->id], $this->mia);
    $this->actingAs($this->noah)->put("/refer/{$one->id}/home", ['home' => $theirs->id])->assertNotFound();
    $this->put("/refer/{$one->id}/home", ['home' => $home->id])->assertSessionHasNoErrors();
    expect($one->refresh()->step)->toBe('listed');
    app(Listings::class)->save($home, ['status' => 'sold', 'sold_price' => 910000], $this->noah);
    expect($one->refresh()->step)->toBe('won')->and($one->ended_at)->not->toBeNull();
    app(Listings::class)->save($home, ['status' => 'active'], $this->noah);
    expect($one->refresh()->step)->toBe('listed')->and($one->ended_at)->toBeNull();
});

it('closes one with a reason, and forgets the details after a year', function (): void {
    ($this->send)();
    $one = Referral::query()->sole();
    $this->actingAs($this->mia)->put("/admin/referrals/{$one->id}/end", ['won' => false, 'why' => 'x'])->assertNotFound();
    $this->actingAs($this->hq)->put("/admin/referrals/{$one->id}/end", ['won' => false, 'why' => ''])->assertSessionHasErrors('why');
    $this->put("/admin/referrals/{$one->id}/end", ['won' => false, 'why' => 'They keep the home'])->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->get('/refer')->assertInertia(fn ($page) => $page->where('sent.0.why', 'They keep the home'));
    $this->travel(13)->months();
    $this->artisan('referrals:forget')->assertSuccessful();
    expect($one->refresh()->name)->toBe('Someone')->and($one->phone)->toBeNull();
});

it('sends an invoice when the home of a referred seller is sold, and divides what was paid over six levels', function (): void {
    foreach (['referrals.bonus', 'referrals.pay', 'billing.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    app(Settings::class)->set('billing.seller-name', 'Sample Seller Pty Ltd', 'test');
    app(Settings::class)->set('billing.seller-abn', '51824753556', 'test');
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    // Ella invited Mia, and Finn invited Ella. The account of Ella is stopped.
    $finn = User::factory()->create(['name' => 'Finn']);
    $ella = User::factory()->create(['name' => 'Ella', 'introduced_by' => $finn->id, 'suspended_at' => now()]);
    $this->mia->forceFill(['introduced_by' => $ella->id])->save();

    ($this->send)();
    $one = Referral::query()->sole();
    app(Desk::class)->offer($one, $this->noah->id, $this->hq);
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => true])->assertSessionHasErrors('rate');
    // Lower than SRE allows is refused. What the browser sends with the answer never counts.
    $this->put('/refer/value', ['rate' => '0.1'])->assertSessionHasErrors('rate');
    $this->put('/refer/value', ['rate' => '0.5'])->assertSessionHasNoErrors();
    $this->put("/refer/{$one->id}/answer", ['yes' => true, 'agree' => true, 'rate' => 1])->assertSessionHasNoErrors();
    expect($one->refresh()->rate)->toBe(50);

    $home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'price' => 900000, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id, 'headline' => 'A', 'description' => 'B', 'beds' => 3, 'baths' => 1], $this->noah);
    $this->put("/refer/{$one->id}/home", ['home' => $home->id])->assertSessionHasNoErrors();

    // Without a sold price nothing is asked for.
    app(Listings::class)->save($home, ['status' => 'sold'], $this->noah);
    $bonus = SellerBonus::query()->sole();
    expect($bonus->status)->toBe('waiting')->and($bonus->bill_id)->toBeNull();
    app(Listings::class)->save($home, ['sold_price' => 1100000], $this->noah);
    $bonus->refresh();
    $bill = DB::table('bills')->find($bonus->bill_id);
    expect($bonus->status)->toBe('billed')->and($bonus->amount)->toBe(550000)->and((int) $bill->total)->toBe(550000)->and((int) $bill->gst)->toBe(50000)->and($bill->status)->toBe('open')->and($bill->number)->not->toBeNull()->and($bill->kind)->toBe('referral');
    expect(DB::table('seller_bonus_parts')->count())->toBe(0);

    // The agency pays it, and the agent finds it in their own list of invoices.
    $this->actingAs($this->noah)->get('/billing')->assertOk()->assertInertia(fn ($page) => $page->where('bills.0.id', $bill->id)->where('kinds.leads', 1));
    $this->get("/billing/{$bill->id}")->assertOk();

    DB::table('bills')->where('id', $bill->id)->update(['status' => 'paid', 'paid_at' => now()]);
    app(Bonuses::class)->look((int) $bill->id);
    app(Bonuses::class)->look((int) $bill->id);
    $parts = DB::table('seller_bonus_parts')->orderBy('level')->get();
    expect($parts)->toHaveCount(6)->and($parts->pluck('cents')->map(intval(...))->all())->toBe([200000, 0, 60000, 0, 0, 0])->and($parts[2]->user_id)->toBe($finn->id);
    $wallet = fn (User $user, string $account): int => (int) DB::table('ledger_lines')->where('user_id', $user->id)->where('account', $account)->sum('cents');
    expect($wallet($this->mia, 'pending'))->toBe(200000)->and($wallet($finn, 'pending'))->toBe(60000)->and((int) DB::table('ledger_lines')->sum('cents'))->toBe(0);

    // A later change of the levels leaves this one alone. After the waiting days it is ready.
    $this->actingAs($this->hq)->withoutMiddleware(EnsureRecentSignIn::class)->put('/admin/seller-bonus', ['levels' => [9000, 2000, 0, 0, 0, 0], 'least' => 25])->assertSessionHasErrors('levels');
    $this->put('/admin/seller-bonus', ['levels' => [1000, 0, 0, 0, 0, 0], 'least' => 30])->assertSessionHasNoErrors();
    $this->travel(15)->days();
    $this->artisan('referrals:settle')->assertSuccessful();
    expect($wallet($this->mia, 'pending'))->toBe(0)->and($wallet($this->mia, 'ready'))->toBe(200000);
    expect(app(Ledger::class)->recent($this->mia->id)[0]['why'])->toBe(["SRB, level 1: 40% of \$5,000.00, invoice {$bill->number}"]);

    // All of the money goes back: nobody keeps a part of it.
    DB::table('bills')->where('id', $bill->id)->update(['refunded' => 550000]);
    DB::table('refunds')->insert(['bill_id' => $bill->id, 'amount' => 550000, 'gst' => 50000, 'status' => 'done', 'reason' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    app(Bonuses::class)->look((int) $bill->id);
    expect($wallet($this->mia, 'ready'))->toBe(0);

    $this->get('/admin/seller-bonus')->assertOk()->assertInertia(fn ($page) => $page->where('least', 30)->where('bonuses.0.price', 1100000)->has('bonuses.0.parts', 6));
    $this->actingAs($finn)->get('/refer')->assertOk()->assertInertia(fn ($page) => $page->where('bonuses.0.level', 3))->assertDontSee('Grace');
    $this->get('/admin/seller-bonus')->assertNotFound();
});

it('takes the invoice back when the sale falls through, and shows parts without a wallet while that is off', function (): void {
    foreach (['referrals.bonus', 'billing.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    app(Settings::class)->set('billing.seller-name', 'Sample Seller Pty Ltd', 'test');
    app(Settings::class)->set('billing.seller-abn', '51824753556', 'test');
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    ($this->send)();
    $one = Referral::query()->sole();
    $one->update(['step' => 'won', 'rate' => 25, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id]);
    $bonuses = app(Bonuses::class);
    $bonuses->sold($one, 800000);
    $first = SellerBonus::query()->sole();
    $bonuses->fellThrough($one);
    expect($first->refresh()->status)->toBe('cancelled')->and(DB::table('bills')->value('status'))->toBe('cancelled');
    // Sold again, for another price: a new invoice.
    $bonuses->sold($one, 810000);
    $bonuses->sold($one, 820000);
    expect($first->refresh()->amount)->toBe(202500)->and(DB::table('bills')->count())->toBe(2);
    DB::table('bills')->where('id', $first->bill_id)->update(['status' => 'paid', 'paid_at' => now()]);
    $bonuses->look((int) $first->bill_id);
    expect((int) DB::table('seller_bonus_parts')->where('level', 1)->value('cents'))->toBeGreaterThan(0)->and(DB::table('ledger_lines')->count())->toBe(0);
});

it('makes the listing of a referred owner with one press', function (string $kind, bool $isRental): void {
    ($this->send)(['kind' => $kind, 'street' => '2/14 Sample Street'])->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    app(Desk::class)->offer($one, $this->noah->id, $this->hq);
    $this->actingAs($this->noah)->post("/refer/{$one->id}/listing")->assertNotFound();
    $this->put("/refer/{$one->id}/answer", ['yes' => true]);
    expect($this->get("/leads/{$one->refresh()->lead_id}")->inertiaProps('lead.mayList'))->toBe($one->id);
    $this->post("/refer/{$one->id}/listing")->assertRedirect();
    $home = Listing::query()->sole();
    expect($home->only(['unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'is_rental', 'agent_id', 'agency_id']))->toBe(['unit' => '2', 'street_number' => '14', 'street' => 'Sample Street', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'is_rental' => $isRental, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id])
        ->and($one->refresh()->only(['step', 'listing_id']))->toBe(['step' => 'listed', 'listing_id' => $home->id]);
    $this->get("/listings/{$home->id}/edit")->assertOk();
    $this->post("/refer/{$one->id}/listing")->assertNotFound();
})->with([['seller', false], ['investor', true]]);

it('gives an agent three days, then takes the lead back', function (): void {
    ($this->send)(['kind' => 'tenant', 'agreement' => Desk::agreement('Noah Reid')]);
    $one = Referral::query()->sole();
    expect($one->code())->toBe('TEN'.now('Australia/Melbourne')->year.str_pad((string) $one->id, 5, '0', STR_PAD_LEFT));
    $this->travel(2)->days();
    $this->artisan('referrals:expire')->assertSuccessful();
    expect($one->refresh()->step)->toBe('offered');

    $this->travel(25)->hours();
    // Before the clock comes by, a late yes is refused too.
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => true])->assertSessionHasErrors('yes');
    expect($one->refresh()->step)->toBe('new')->and(Lead::query()->count())->toBe(0);
    $page = $this->get('/refer?kind=tenant');
    expect($page->inertiaProps('mine.0.state'))->toBe('expired')->and(json_encode($page->inertiaProps('mine')))->not->toContain('Ward')->not->toContain('0400');
    $this->actingAs($this->mia)->get('/refer')->assertInertia(fn ($page) => $page->where('sent.0.state', 'expired'));
    expect(($this->alerts)($this->mia))->toBe(['Noah Reid did not answer about Grace Ward']);
    $this->get('/refer?kind=buyer')->assertInertia(fn ($page) => $page->has('sent', 0));
    expect($this->get('/refer/table')->streamedContent())->toContain($one->code())->toContain('expired');
});

it('finds only agents, and tells two with one name apart', function (): void {
    $twin = User::factory()->create(['name' => 'Noah Reid', 'share_code' => 'TWIN2345']);
    app(People::class)->add($twin, Role::Agent, Agency::query()->create(['name' => 'Bay Homes', 'owner_id' => $twin->id]), 'active');
    $boss = User::factory()->create(['name' => 'Noah Boss']);
    app(People::class)->add($boss, Role::Agency, $this->agency, 'active');
    $found = $this->actingAs($this->mia)->getJson('/refer/agents?q=noah')->assertOk()->json();
    expect($found)->toHaveCount(2)->and(array_unique(array_column($found, 'name')))->toBe(['Noah Reid'])->and(array_column($found, 'code'))->toContain('TWIN2345')->and(array_column($found, 'agency'))->toContain('Coast Realty');
});

it('invites an agent who is not here, and gives them the lead after they joined', function (): void {
    $with = ['agent' => null, 'invites' => true, 'invite' => ['first' => 'Ruby', 'last' => 'Lane', 'phone' => '0400 557 200', 'email' => 'Ruby@Example.test']];
    ($this->send)([...$with, 'invite' => ['first' => '', 'last' => '', 'phone' => '', 'email' => 'wrong']])->assertSessionHasErrors(['invite.first', 'invite.last', 'invite.phone', 'invite.email']);
    ($this->send)([...$with, 'invite' => [...$with['invite'], 'email' => $this->mia->email]])->assertSessionHasErrors('invite.email');
    ($this->send)($with)->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    expect($one->only(['step', 'wish_id']))->toBe(['step' => 'new', 'wish_id' => null])->and($one->invited['email'])->toBe('ruby@example.test');

    $this->actingAs($this->hq)->get("/admin/referrals?open={$one->id}")->assertInertia(fn ($page) => $page->where('open.invited.name', 'Ruby Lane')->where('open.wish', null));
    $ruby = User::factory()->create(['name' => 'Ruby Lane', 'email' => 'ruby@example.test']);
    app(People::class)->add($ruby, Role::Agent, $this->agency, 'active');
    $this->get("/admin/referrals?open={$one->id}")->assertInertia(fn ($page) => $page->where('open.wish.name', 'Ruby Lane'));
});

it('lets SRE set the lowest value of each agent, which the agent can only raise', function (): void {
    app(Features::class)->change('referrals.bonus', Audience::Everyone, 'test');
    $this->actingAs($this->noah)->get('/refer/value')->assertInertia(fn ($page) => $page->where('least', 15)->where('rate', 15));
    $this->put("/admin/lead-values/{$this->noah->id}", ['least' => 0.3])->assertNotFound();
    $this->put('/refer/value', ['rate' => 0.25])->assertSessionHasNoErrors();
    $this->actingAs($this->hq)->put("/admin/lead-values/{$this->noah->id}", ['least' => 0.2])->assertSessionHasNoErrors();
    $this->get('/admin/lead-values?search=noah')->assertInertia(fn ($page) => $page->has('agents', 1)->where('agents.0.least', 20)->where('agents.0.rate', 25)->where('agents.0.own', true));
    $this->put("/admin/lead-values/{$this->noah->id}", ['least' => 0.4])->assertSessionHasNoErrors();
    $this->actingAs($this->noah)->get('/refer/value')->assertInertia(fn ($page) => $page->where('least', 40)->where('rate', 40));
    $this->put('/refer/value', ['rate' => 0.39])->assertSessionHasErrors('rate');
    $this->put('/refer/value', ['rate' => 9])->assertSessionHasErrors('rate');
    $this->actingAs($this->mia)->get('/refer/value')->assertNotFound();
});

it('filters the leads of SRE, and saves them as a file', function (): void {
    ($this->send)();
    ($this->send)(['kind' => 'tenant', 'name' => 'Ivy Cole', 'phone' => '0400 557 104', 'email' => 'ivy@example.test', 'agreement' => Desk::agreement('Noah Reid')]);
    $grace = Referral::query()->where('name', 'Grace Ward')->sole();
    $today = now('Australia/Melbourne')->toDateString();
    $see = fn (string $ask): array => array_column($this->actingAs($this->hq)->get("/admin/referrals?{$ask}")->assertOk()->inertiaProps('rows'), 'name');
    expect($see('kind=seller'))->toBe(['Grace Ward'])->and($see('given=yes'))->toBe(['Ivy Cole'])->and($see('given=no'))->toBe(['Grace Ward'])->and($see('state=pending'))->toHaveCount(2)->and($see('state=accepted'))->toBe([])
        ->and($see("search={$grace->code()}"))->toBe(['Grace Ward'])->and($see('member=mia&agent=noah'))->toHaveCount(2)->and($see('member=nobody'))->toBe([])->and($see("from={$today}&to={$today}"))->toHaveCount(2)->and($see('to=2020-01-01'))->toBe([]);
    $this->actingAs($this->noah)->put('/refer/'.Referral::query()->where('name', 'Ivy Cole')->value('id').'/answer', ['yes' => false]);
    expect($see('state=rejected'))->toBe(['Ivy Cole']);
    expect($this->get('/admin/referrals/table?kind=tenant')->streamedContent())->toContain('Ivy Cole')->not->toContain('Grace Ward');
    $this->actingAs($this->mia)->get('/admin/referrals/table')->assertNotFound();
});

it('shows four kinds of leads in the menu, and none to an agency', function (): void {
    $menu = fn (User $user): array => array_column($this->actingAs($user)->get('/refer')->inertiaProps('menu') ?? [], 'href');
    expect($menu($this->mia))->toContain('/refer?kind=buyer', '/refer?kind=seller', '/refer?kind=investor', '/refer?kind=tenant')->and($menu($this->noah))->toContain('/refer?kind=tenant');
    $boss = User::query()->where('name', 'Olivia Hart')->sole();
    $member = app(People::class)->add($boss, Role::Agency, $this->agency, 'active');
    $boss->forceFill(['last_role' => (string) $member->id])->save();
    expect(implode(' ', array_column($this->actingAs($boss)->get('/dashboard')->inertiaProps('menu'), 'href')))->not->toContain('/refer');
});

it('lets the agent say that a buyer bought, and take it back', function (): void {
    ($this->send)(['kind' => 'buyer', 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    $this->actingAs($this->noah)->put("/refer/{$one->id}/done", ['done' => true])->assertStatus(409);
    $this->put("/refer/{$one->id}/answer", ['yes' => true]);
    $this->put("/refer/{$one->id}/done", ['done' => true])->assertSessionHasNoErrors();
    expect($one->refresh()->step)->toBe('won');
    $this->put("/refer/{$one->id}/done", ['done' => false]);
    expect($one->refresh()->step)->toBe('working');
    $this->actingAs($this->mia)->put("/refer/{$one->id}/done", ['done' => true])->assertNotFound();
});

it('asks an agent for the percentage once, and never for an investor', function (): void {
    app(Features::class)->change('referrals.bonus', Audience::Everyone, 'test');
    $new = function (string $kind, string $name, string $phone): Referral {
        ($this->send)(['kind' => $kind, 'name' => $name, 'phone' => $phone, 'email' => strtolower($name).'@example.test'])->assertSessionHasNoErrors();
        $one = Referral::query()->latest('id')->firstOrFail();
        app(Desk::class)->offer($one, $this->noah->id, $this->hq);

        return $one;
    };
    // An investor lets a home. There is no part of a sold price.
    $investor = $new('investor', 'Harry', '0400 557 201');
    $this->actingAs($this->noah)->getJson('/refer/waiting')->assertJson(['asksValue' => true]);
    $this->put("/refer/{$investor->id}/answer", ['yes' => true])->assertSessionHasNoErrors();
    expect($investor->refresh()->only(['step', 'rate']))->toBe(['step' => 'working', 'rate' => null]);

    $first = $new('seller', 'Grace', '0400 557 202');
    $second = $new('seller', 'Lily', '0400 557 203');
    $third = $new('seller', 'Max', '0400 557 204');
    $this->actingAs($this->noah)->put("/refer/{$first->id}/answer", ['yes' => true])->assertSessionHasErrors('rate');
    $this->put("/refer/{$first->id}/answer", ['yes' => true, 'rate' => 0.1])->assertSessionHasErrors(['rate' => 'At least 0.15%. SRE set this for you.']);
    expect($first->refresh()->step)->toBe('offered');
    $this->put("/refer/{$first->id}/answer", ['yes' => true, 'rate' => 0.2])->assertSessionHasNoErrors()->assertSessionHas('message', 'Accepted. Call Grace soon: the number is here now. You pay 0.2% of the price when it is sold.');
    // From now on one press is enough, and a number in the request changes nothing.
    $this->put("/refer/{$second->id}/answer", ['yes' => true, 'rate' => 4])->assertSessionHasNoErrors();
    expect($first->refresh()->rate)->toBe(20)->and($second->refresh()->rate)->toBe(20);
    $this->getJson('/refer/waiting')->assertJson(['asksValue' => false]);
    // SRE lifts the lowest above it: the agent agrees again, once.
    $this->actingAs($this->hq)->put("/admin/lead-values/{$this->noah->id}", ['least' => 0.3])->assertSessionHasNoErrors();
    $this->actingAs($this->noah)->put("/refer/{$third->id}/answer", ['yes' => true])->assertSessionHasErrors('rate');
    $this->put('/refer/value', ['rate' => 0.3])->assertSessionHasNoErrors();
    $this->put("/refer/{$third->id}/answer", ['yes' => true])->assertSessionHasNoErrors();
    expect($third->refresh()->rate)->toBe(30)->and($first->refresh()->rate)->toBe(20);
});

it('says who made the lead, without the surname for an agent', function (): void {
    $this->mia->forceFill(['share_code' => 'MIA23456'])->save();
    ($this->send)(['kind' => 'buyer', 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasNoErrors();
    $page = $this->actingAs($this->noah)->get('/refer?kind=buyer');
    expect($page->inertiaProps('mine.0.from'))->toBe(['name' => 'Mia', 'role' => 'Socialiser', 'code' => 'MIA23456']);
    expect($this->get('/refer/table?side=mine')->streamedContent())->toContain('Created by')->toContain('MIA23456')->not->toContain('Mia Chen');
    $this->actingAs($this->hq)->get('/admin/referrals')->assertInertia(fn ($page) => $page->where('rows.0.from', 'Mia Chen')->where('rows.0.fromRole', 'Socialiser'));
    expect($this->get('/admin/referrals/table')->streamedContent())->toContain('Mia Chen')->toContain('MIA23456');
});

it('gives the lead back to an agent whom the member invited, and calls a member who waits too long', function (): void {
    ($this->send)(['agent' => null, 'invites' => true, 'invite' => ['first' => 'Ruby', 'last' => 'Lane', 'phone' => '0400 557 200', 'email' => 'ruby@example.test']])->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    $this->actingAs($this->hq)->get('/admin/work')->assertDontSee('Grace Ward');
    $this->put("/admin/referrals/{$one->id}/offer")->assertNotFound();
    $this->travel(25)->hours();
    $this->get('/admin/work')->assertSee('Call Mia Chen, who has to choose another agent');
    $ruby = User::factory()->create(['name' => 'Ruby Lane', 'email' => 'ruby@example.test']);
    app(People::class)->add($ruby, Role::Agent, $this->agency, 'active');
    $this->artisan('referrals:expire')->assertSuccessful();
    expect($one->refresh()->wish_id)->toBe($ruby->id);
    $this->get('/admin/work')->assertSee('Submit it to Ruby Lane');
});

it('takes one person for two properties, and the same property once', function (): void {
    ($this->send)()->assertSessionHasNoErrors();
    ($this->send)(['street' => '3 BAY RD.'])->assertSessionHasErrors('name');
    ($this->send)(['street' => '5 Bay Road'])->assertSessionHasNoErrors();
    ($this->send)(['suburb' => 'Geelong', 'postcode' => '3220'])->assertSessionHasNoErrors();
    expect(Referral::query()->count())->toBe(3);

    // A buyer without a home goes out once, and for each home once.
    $buyer = ['kind' => 'buyer', 'details' => [], 'agreement' => Desk::agreement('Noah Reid'), 'street' => null, 'suburb' => null];
    ($this->send)($buyer)->assertSessionHasNoErrors();
    ($this->send)($buyer)->assertSessionHasErrors('name');
    $home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '8', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'price' => 900000, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id], $this->noah);
    ($this->send)([...$buyer, 'home_id' => $home->id])->assertSessionHasNoErrors();
    ($this->send)([...$buyer, 'home_id' => $home->id])->assertSessionHasErrors('name');
});

it('asks the rent of a shop for a year, and of a home for a week', function (string $type, string $label): void {
    ($this->send)(['kind' => 'investor', 'details' => ['type' => $type, 'when' => 'three', 'value' => 52000, 'tenure' => 'empty']])->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    expect(array_column(Details::lines($one->kind, $one->details), 'value', 'label'))->toHaveKey($label, '$52,000');
})->with([['commercial', 'Rent a year, about'], ['residential', 'Rent a week, about']]);
