<?php

declare(strict_types=1);

namespace App\Modules\Referrals\Tests;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Lead;
use App\Modules\Leads\LeadWork;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Referrals\Bonuses;
use App\Modules\Referrals\Desk;
use App\Modules\Referrals\Kind;
use App\Modules\Referrals\SellerBonus;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    foreach (['module.referrals', 'leads.on', 'referrals.tenant', 'referrals.pay', 'billing.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    app(Settings::class)->set('referrals.code', false, 'test');
    app(Settings::class)->set('billing.seller-name', 'Sample Seller Pty Ltd', 'test');
    app(Settings::class)->set('billing.seller-abn', '51824753556', 'test');
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    $this->hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $this->ella = User::factory()->create(['name' => 'Ella']);
    $this->mia = User::factory()->create(['name' => 'Mia', 'introduced_by' => $this->ella->id]);
    app(People::class)->add($this->mia, Role::Socialiser, null, 'active');
    $this->owner = User::factory()->create(['name' => 'Olivia']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->noah = User::factory()->create(['name' => 'Noah']);
    app(People::class)->add($this->noah, Role::Agent, $this->agency, 'active');
    $this->one = app(Desk::class)->send($this->mia, Role::Socialiser, Kind::Tenant, ['name' => 'Tim Tenant', 'phone' => '0491 570 156', 'email' => 'tim@example.test', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'agreement' => 'yes', 'details' => ['when' => 'now']], $this->noah->id);
    // An investor lead of a commercial property, accepted and listed.
    $this->shop = function (array $with): array {
        $one = app(Desk::class)->send($this->mia, Role::Socialiser, Kind::Investor, ['name' => 'Sam Shop', 'phone' => '0491 570 157', 'email' => 'sam@example.test', 'street' => '9 Market Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'agreement' => 'yes', 'details' => ['type' => 'commercial', 'value' => 96, 'when' => 'now']], $this->noah->id);
        app(Desk::class)->offer($one, $this->noah->id, $this->hq);
        app(Desk::class)->answer($one, $this->noah, true);
        $home = app(Listings::class)->save(new Listing, ['kind' => 'commercial', 'status' => 'active', 'is_rental' => true, 'street_number' => '9', 'street' => 'Market Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id, ...$with], $this->noah);
        app(Desk::class)->listed($one, $home->id, $this->noah);

        return [$one, $home];
    };
});

it('writes an invoice of one week of rent when a commercial property from a lead is let, and divides what was paid', function (): void {
    [$one, $home] = ($this->shop)(['terms' => ['rent_year' => 5000], 'rent_week' => 96]);
    app(Settings::class)->set('referrals.agency-pays', true, 'test');
    expect(SellerBonus::query()->exists())->toBeFalse();
    app(Listings::class)->save($home, ['status' => 'let'], $this->noah);
    $bonus = SellerBonus::query()->sole();
    $bill = DB::table('bills')->find($bonus->bill_id);
    // $5,000 divided by 52 is $96.15.
    expect($bonus->only(['kind', 'status', 'price', 'amount']))->toBe(['kind' => 'tenant-commercial', 'status' => 'billed', 'price' => 5000, 'amount' => 9615])->and((int) $bill->total)->toBe(9615)->and($one->refresh()->step)->toBe('won')->and((string) DB::table('bill_lines')->where('bill_id', $bill->id)->value('words'))->toContain('one week of $5,000 a year');

    // The agency pays here, because HQ set it so. The agent reads who has the invoice.
    $this->actingAs($this->noah)->get('/refer')->assertInertia(fn ($page) => $page->where('mine.0.bill', ['cents' => 9615, 'isPaid' => false])->where('mine.0.payer', $this->agency->name));
    expect(DB::table('alerts')->where('user_id', $this->noah->id)->pluck('title')->all())->toContain('The invoice for your lead went to '.$this->agency->name);

    // Saved once more: still one invoice.
    app(Listings::class)->save($home, ['headline' => 'New words'], $this->noah);
    expect(DB::table('bills')->count())->toBe(1);

    DB::table('bills')->where('id', $bill->id)->update(['status' => 'paid', 'paid_at' => now()]);
    app(Bonuses::class)->look((int) $bill->id);
    // $96.15 is $87.41 without GST: 32.5% for who sent the owner, 6% for who invited them, and the rest for SRE.
    expect($bonus->refresh()->divided)->toBe(8741)->and(DB::table('seller_bonus_parts')->orderBy('level')->pluck('cents')->map(intval(...))->all())->toBe([2840, 524, 0, 0, 0, 0])->and((int) DB::table('ledger_lines')->sum('cents'))->toBe(0);
    $this->actingAs($this->mia)->get('/refer')->assertInertia(fn ($page) => $page->where('bonuses.0.of', 'owner')->where('bonuses.0.cents', 2840));
    $this->actingAs($this->hq)->get('/admin/tenant-bonus')->assertOk()->assertInertia(fn ($page) => $page->where('kind', 'tenant-commercial')->where('sums.given', 3364)->has('bonuses', 1));
    $this->get('/admin/seller-bonus')->assertInertia(fn ($page) => $page->has('bonuses', 0));
});

it('counts one week of the rent', function (int $year, int $cents): void {
    expect(Bonuses::week($year))->toBe($cents);
})->with([[5000, 9615], [52000, 100000], [100000, 192308], [1, 2]]);

it('writes no invoice for a home, without a lead, or while the switch is off', function (array $with, bool $isOn): void {
    app(Features::class)->change('referrals.tenant', $isOn ? Audience::Everyone : Audience::Off, 'test');
    [$one, $home] = ($this->shop)($with);
    app(Listings::class)->save($home, ['status' => 'let'], $this->noah);
    expect($one->refresh()->step)->toBe('won')->and(SellerBonus::query()->exists())->toBeFalse()->and(DB::table('bills')->exists())->toBeFalse();
})->with([[['kind' => 'residential', 'rent_week' => 600], true], [['terms' => ['rent_year' => 5000], 'rent_week' => 96], false]]);

it('writes no invoice for a commercial property that came from nobody', function (): void {
    [$one, $home] = ($this->shop)(['terms' => ['rent_year' => 5000], 'rent_week' => 96]);
    $one->update(['listing_id' => null, 'step' => 'working']);
    app(Listings::class)->save($home, ['status' => 'let'], $this->noah);
    expect(SellerBonus::query()->exists())->toBeFalse();
});

it('uses the weekly rent when nobody wrote the one for a year', function (): void {
    [, $home] = ($this->shop)(['rent_week' => 250]);
    app(Listings::class)->save($home, ['status' => 'let'], $this->noah);
    expect(SellerBonus::query()->sole()->amount)->toBe(25000);
});

it('asks nothing for a tenant, and sends no invoice when they move in', function (): void {
    $this->actingAs($this->noah)->put("/refer/{$this->one->id}/answer", ['yes' => true])->assertSessionHasNoErrors();
    $lead = Lead::query()->findOrFail($this->one->refresh()->lead_id);
    app(LeadWork::class)->move($lead, $lead->stages()->firstWhere('kind', 'won'), $this->noah, null, null);
    expect(SellerBonus::query()->exists())->toBeFalse()->and($this->one->refresh()->step)->toBe('won');
    app(LeadWork::class)->move($lead->refresh(), $lead->stages()->firstWhere('kind', 'open'), $this->noah, null, null);
    expect($this->one->refresh()->step)->toBe('working');
});

it('saves the levels of the tenant bonus', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($this->hq)->put('/admin/tenant-bonus', ['levels' => [5000, 1000, 0, 0, 0, 0], 'least' => null])->assertSessionHasNoErrors();
    expect(array_values(app(Bonuses::class)->levels('tenant-commercial')))->toBe([5000, 1000, 0, 0, 0, 0]);
    $this->put('/admin/tenant-bonus', ['levels' => [9000, 2000, 0, 0, 0, 0], 'least' => null])->assertSessionHasErrors('levels');
    $this->actingAs($this->noah)->get('/admin/tenant-bonus')->assertNotFound();
});

it('lets the agency make no new lead until HQ allows it', function (): void {
    $this->actingAs($this->owner)->post('/refer', ['kind' => 'buyer'])->assertRedirect()->assertSessionHas('tone', 'bad');
    $this->post('/leads', [])->assertSessionHas('tone', 'bad');
    $this->get('/leads')->assertOk()->assertInertia(fn ($page) => $page->where('mayAdd', false));
    app(Settings::class)->set('leads.by-agency', true, 'test');
    $this->get('/leads')->assertInertia(fn ($page) => $page->where('mayAdd', true));
    $this->post('/refer', ['kind' => 'buyer'])->assertSessionHasErrors('name');
});

it('counts the seller bonus from the sold price', function (int $price, int $rate, int $cents): void {
    app(Features::class)->change('referrals.bonus', Audience::Everyone, 'test');
    $this->one->update(['kind' => Kind::Seller, 'rate' => $rate, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id]);
    app(Bonuses::class)->sold($this->one->refresh(), $price);
    expect(SellerBonus::query()->sole()->amount)->toBe($cents)->and((int) DB::table('bills')->value('total'))->toBe($cents);
})->with([[500000, 15, 75000], [900000, 25, 225000], [735500, 15, 110325]]);

it('sends the invoice for a lead to the agent who took it, who pays it alone', function (): void {
    [, $home] = ($this->shop)(['terms' => ['rent_year' => 5000], 'rent_week' => 96]);
    app(Listings::class)->save($home, ['status' => 'let'], $this->noah);
    $bill = DB::table('bills')->find(SellerBonus::query()->sole()->bill_id);
    $payer = DB::table('payers')->find($bill->payer_id);
    expect($payer->user_id)->toBe($this->noah->id)->and($payer->agency_id)->toBeNull();

    $this->actingAs($this->noah)->get("/billing/{$bill->id}")->assertOk();
    $this->get('/billing')->assertInertia(fn ($page) => $page->where('bills.0.id', $bill->id));
    $this->actingAs($this->owner)->get("/billing/{$bill->id}")->assertNotFound();
});
