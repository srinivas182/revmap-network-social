<?php

declare(strict_types=1);

namespace App\Modules\Referrals\Tests;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Lead;
use App\Modules\Leads\LeadWork;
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
    $this->levels = [3250, 600, 400, 300, 250, 200, 0, 0];
});

it('asks the agent for a fee, writes the invoice when the tenant moves in, and divides what was paid', function (): void {
    $this->actingAs($this->noah)->put("/refer/{$this->one->id}/answer", ['yes' => true])->assertSessionHasErrors(['fee', 'agree']);
    $this->put("/refer/{$this->one->id}/answer", ['yes' => true, 'agree' => true, 'fee' => '99'])->assertSessionHasErrors(['fee' => 'At least $100.']);
    $this->put("/refer/{$this->one->id}/answer", ['yes' => true, 'agree' => true, 'fee' => '220'])->assertSessionHasNoErrors();
    $lead = Lead::query()->findOrFail($this->one->refresh()->lead_id);
    expect($this->one->fee)->toBe(220)->and(SellerBonus::query()->exists())->toBeFalse();

    $won = $lead->stages()->firstWhere('kind', 'won');
    app(LeadWork::class)->move($lead, $won, $this->noah, null, null);
    $bonus = SellerBonus::query()->sole();
    $bill = DB::table('bills')->find($bonus->bill_id);
    expect($bonus->kind)->toBe('tenant')->and($bonus->status)->toBe('billed')->and((int) $bill->total)->toBe(22000)->and($this->one->refresh()->step)->toBe('won')->and((string) DB::table('bill_lines')->where('bill_id', $bill->id)->value('words'))->toContain('Tim Tenant');

    DB::table('bills')->where('id', $bill->id)->update(['status' => 'paid', 'paid_at' => now()]);
    app(Bonuses::class)->look((int) $bill->id);
    // $220 is $200 without GST: 32.5% for who sent the tenant, 6% for who invited them, and the rest for SRE.
    expect(DB::table('seller_bonus_parts')->orderBy('level')->pluck('cents')->map(intval(...))->all())->toBe([6500, 1200, 0, 0, 0, 0, 0, 0])->and((int) DB::table('ledger_lines')->sum('cents'))->toBe(0);
    $this->actingAs($this->mia)->get('/refer')->assertInertia(fn ($page) => $page->where('bonuses.0.tenant', true)->where('bonuses.0.cents', 6500));
    $this->actingAs($this->hq)->get('/admin/tenant-bonus')->assertOk()->assertInertia(fn ($page) => $page->where('kind', 'tenant')->where('sums.given', 7700)->has('bonuses', 1));
    $this->get('/admin/tenant-bonus?for=commercial')->assertInertia(fn ($page) => $page->where('kind', 'tenant-commercial')->has('bonuses', 0));
    $this->get('/admin/seller-bonus')->assertInertia(fn ($page) => $page->has('bonuses', 0));
});

it('takes the invoice back when the agent takes the stage back', function (): void {
    $this->actingAs($this->noah)->put("/refer/{$this->one->id}/answer", ['yes' => true, 'agree' => true, 'fee' => 150])->assertSessionHasNoErrors();
    $lead = Lead::query()->findOrFail($this->one->refresh()->lead_id);
    app(LeadWork::class)->move($lead, $lead->stages()->firstWhere('kind', 'won'), $this->noah, null, null);
    app(LeadWork::class)->move($lead->refresh(), $lead->stages()->firstWhere('kind', 'open'), $this->noah, null, null);
    expect(SellerBonus::query()->sole()->status)->toBe('cancelled')->and(DB::table('bills')->value('status'))->toBe('cancelled')->and($this->one->refresh()->step)->toBe('working');
});

it('asks for no fee while the switch is off', function (): void {
    app(Features::class)->change('referrals.tenant', Audience::Off, 'test');
    $this->actingAs($this->noah)->put("/refer/{$this->one->id}/answer", ['yes' => true])->assertSessionHasNoErrors();
    $lead = Lead::query()->findOrFail($this->one->refresh()->lead_id);
    app(LeadWork::class)->move($lead, $lead->stages()->firstWhere('kind', 'won'), $this->noah, null, null);
    expect(SellerBonus::query()->exists())->toBeFalse()->and($this->one->refresh()->step)->toBe('won');
});

it('keeps the levels for homes and for shops apart', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($this->hq)->put('/admin/tenant-bonus?for=commercial', ['levels' => [5000, 1000, 0, 0, 0, 0, 0, 0], 'least' => 200])->assertSessionHasNoErrors();
    expect(array_values(app(Bonuses::class)->levels('tenant-commercial')))->toBe([5000, 1000, 0, 0, 0, 0, 0, 0])->and(array_values(app(Bonuses::class)->levels('tenant')))->toBe($this->levels)->and(app(Bonuses::class)->leastFee())->toBe(200);
    $this->put('/admin/tenant-bonus', ['levels' => [9000, 2000, 0, 0, 0, 0, 0, 0], 'least' => 200])->assertSessionHasErrors('levels');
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
