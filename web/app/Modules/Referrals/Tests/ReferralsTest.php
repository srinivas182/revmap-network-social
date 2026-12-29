<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Messages\SendText;
use App\Modules\People\Agency;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Modules\Referrals\Bonuses;
use App\Modules\Referrals\Desk;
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
    $this->send = fn (array $with = []) => $this->actingAs($this->mia)->post('/refer', ['kind' => 'seller', 'name' => 'Grace Ward', 'phone' => '0400 557 100', 'street' => '3 Bay Road', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'details' => ['type' => 'residential', 'when' => 'three', 'value' => 900000], 'agree' => true, 'agreement' => Desk::agreement('Social Real Estate'), ...$with]);
    $this->alerts = fn (User $user): array => DB::table('alerts')->where('user_id', $user->id)->orderBy('id')->pluck('title')->all();
});

it('sends a buyer to the chosen agent, who accepts before seeing a number', function (): void {
    expect($this->actingAs($this->mia)->getJson('/refer/agents?q=noah')->assertOk()->json('0.agreement'))->toBe(Desk::agreement('Noah Reid'));
    $home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '8', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'price' => 900000, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id], $this->noah);
    expect($this->getJson("/refer/homes?agent={$this->noah->id}&kind=buyer")->json('0.id'))->toBe($home->id)->and($this->getJson("/refer/homes?agent={$this->noah->id}&kind=tenant")->json())->toBe([]);
    ($this->send)(['kind' => 'buyer', 'suburb' => null])->assertSessionHasErrors('agent');
    ($this->send)(['kind' => 'buyer', 'details' => [], 'agent' => $this->noah->id, 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasErrors('details.when');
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

it('goes to SRE when the chosen agent rejects, and the sender hears it', function (): void {
    ($this->send)(['kind' => 'tenant', 'agent' => $this->noah->id, 'agreement' => Desk::agreement('Noah Reid')]);
    $one = Referral::query()->sole();
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => false]);
    expect($one->refresh()->step)->toBe('new')->and($one->agent_id)->toBeNull()->and(($this->alerts)($this->mia))->toBe(['Noah Reid cannot take Grace Ward now']);
    $this->actingAs($this->hq)->get('/admin/referrals')->assertInertia(fn ($page) => $page->where('byStep.new', 1));
});

it('keeps a draft for its writer alone', function (): void {
    ($this->send)(['draft' => true, 'name' => ''])->assertSessionHasErrors('name');
    ($this->send)(['draft' => true, 'agree' => false, 'details' => [], 'street' => null])->assertSessionHasNoErrors();
    $one = Referral::query()->sole();
    expect($one->step)->toBe('draft');
    $this->get('/refer')->assertInertia(fn ($page) => $page->where('drafts.0.name', 'Grace Ward')->has('sent', 0)->where('counts.total', 0));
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
    ($this->send)(['name' => 'Harry Moss', 'phone' => '0400 557 101'])->assertSessionHasNoErrors();
    expect(Referral::query()->latest('id')->first()->step)->toBe('new');
});

it('sends a seller to SRE first, then to an agent who says yes', function (): void {
    ($this->send)(['agree' => false])->assertSessionHasErrors('agree');
    ($this->send)(['phone' => null])->assertSessionHasErrors('email');
    ($this->send)()->assertSessionHasNoErrors();
    ($this->send)()->assertSessionHasErrors(['name' => 'You sent this person already. You find them in the list below.']);
    $one = Referral::query()->sole();
    expect($one->step)->toBe('new')->and(Lead::query()->count())->toBe(0);

    $this->actingAs($this->hq)->get('/admin/referrals')->assertOk()->assertInertia(fn ($page) => $page->where('byStep.new', 1)->where('rows.0.name', 'Grace Ward'));
    $this->get('/admin/work')->assertSee('Grace Ward');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->mia->id])->assertSessionHasErrors('agent');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->noah->id])->assertSessionHasNoErrors();

    // Before a yes: a first name and a suburb, no more.
    $page = $this->actingAs($this->noah)->get('/refer')->assertOk();
    expect($page->inertiaProps('mine.0.name'))->toBe('Grace')->and(json_encode($page->inertiaProps('mine')))->not->toContain('Ward')->not->toContain('0400');
    $this->put("/refer/{$one->id}/answer", ['yes' => false]);
    expect($one->refresh()->step)->toBe('new')->and($one->agent_id)->toBeNull();

    $this->actingAs($this->hq)->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->noah->id]);
    $this->actingAs($this->mia)->put("/refer/{$one->id}/answer", ['yes' => true])->assertNotFound();
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => true])->assertRedirect('/leads/'.Lead::query()->sole()->id);
    expect($one->refresh()->step)->toBe('working')->and(($this->alerts)($this->mia))->toBe(['Grace Ward has an agent now']);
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

it('sends an invoice when the home of a referred seller is sold, and divides what was paid over eight levels', function (): void {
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
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => true])->assertSessionHasErrors(['rate', 'agree']);
    $this->put("/refer/{$one->id}/answer", ['yes' => true, 'agree' => true, 'rate' => 24])->assertSessionHasErrors('rate');
    $this->put("/refer/{$one->id}/answer", ['yes' => true, 'agree' => true, 'rate' => 50])->assertSessionHasNoErrors();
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

    DB::table('bills')->where('id', $bill->id)->update(['status' => 'paid', 'paid_at' => now()]);
    app(Bonuses::class)->look((int) $bill->id);
    app(Bonuses::class)->look((int) $bill->id);
    $parts = DB::table('seller_bonus_parts')->orderBy('level')->get();
    expect($parts)->toHaveCount(8)->and($parts->pluck('cents')->map(intval(...))->all())->toBe([200000, 0, 60000, 0, 0, 0, 0, 0])->and($parts[2]->user_id)->toBe($finn->id);
    $wallet = fn (User $user, string $account): int => (int) DB::table('ledger_lines')->where('user_id', $user->id)->where('account', $account)->sum('cents');
    expect($wallet($this->mia, 'pending'))->toBe(200000)->and($wallet($finn, 'pending'))->toBe(60000)->and((int) DB::table('ledger_lines')->sum('cents'))->toBe(0);

    // A later change of the levels leaves this one alone. After the waiting days it is ready.
    $this->actingAs($this->hq)->withoutMiddleware(EnsureRecentSignIn::class)->put('/admin/seller-bonus', ['levels' => [9000, 2000, 0, 0, 0, 0, 0, 0], 'least' => 25])->assertSessionHasErrors('levels');
    $this->put('/admin/seller-bonus', ['levels' => [1000, 0, 0, 0, 0, 0, 0, 0], 'least' => 30])->assertSessionHasNoErrors();
    $this->travel(15)->days();
    $this->artisan('referrals:settle')->assertSuccessful();
    expect($wallet($this->mia, 'pending'))->toBe(0)->and($wallet($this->mia, 'ready'))->toBe(200000);

    // All of the money goes back: nobody keeps a part of it.
    DB::table('bills')->where('id', $bill->id)->update(['refunded' => 550000]);
    DB::table('refunds')->insert(['bill_id' => $bill->id, 'amount' => 550000, 'gst' => 50000, 'status' => 'done', 'reason' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    app(Bonuses::class)->look((int) $bill->id);
    expect($wallet($this->mia, 'ready'))->toBe(0);

    $this->get('/admin/seller-bonus')->assertOk()->assertInertia(fn ($page) => $page->where('least', 30)->where('bonuses.0.price', 1100000)->has('bonuses.0.parts', 8));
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
