<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Billing\FeePlan;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Product;
use App\Modules\Billing\Refund;
use App\Modules\Billing\SettlementAsk;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-05 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::fake(['*' => Http::response(['id' => 'x', 'status' => 'succeeded'])]);
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['billing.on', 'billing.packages', 'billing.settlement'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    foreach (['billing.seller-name' => 'Sample Pty Ltd', 'billing.seller-abn' => '53004085616', 'billing.lender-link' => 'https://lender.example.test/apply'] as $key => $value) {
        app(Settings::class)->set($key, $value, 'test');
    }

    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $member = app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $member->id])->save();
    $this->hq = staff();
    $this->home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'draft', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000]);
    $this->sell = function (string $campaign, int $first): Product {
        $product = Product::query()->create(['kind' => Kind::Listing, 'name' => $campaign, 'is_on' => true, 'rule' => ['campaign' => $campaign, 'first' => $first, 'open' => 50, 'days' => 25]]);
        $product->prices()->create(['starts_on' => '2027-01-01', 'rows' => [['upto' => 2000000, 'amount' => 100000]]]);

        return $product;
    };
});

it('asks the lender, and the home waits until the lender has paid', function (): void {
    $product = ($this->sell)('phased_release', 100);
    $till = app(Till::class);
    $this->actingAs($this->owner);
    $link = $till->buy($this->owner, null, [new Order($product->id, $this->home->id, '1 Bay Road', 500000)], '/publish', settlement: true);
    $bill = Bill::query()->sole();
    expect($link)->toEndWith("/billing/{$bill->id}")->and($bill->status)->toBe('lender')->and($bill->paid_at)->toBeNull()->and($this->home->refresh()->status)->toBe(Status::Draft);
    $this->get("/billing/{$bill->id}")->assertInertia(fn ($page) => $page->where('settlement.link', "https://lender.example.test/apply?order=SRE-{$bill->id}&amount=1000.00")->where('settlement.status', 'asked'));
    // The made-up lender opens only while the link leads to it, and only for whoever asked.
    $this->get("/billing/test-lender?order=SRE-{$bill->id}")->assertNotFound();
    app(Settings::class)->set('billing.lender-link', 'https://stage.example.test/billing/test-lender', 'test');
    $this->get("/billing/test-lender?order=SRE-{$bill->id}")->assertInertia(fn ($page) => $page->component('billing/test-lender')->where('total', 100000)->where('status', 'asked'));
    $this->actingAs($this->hq)->get("/billing/test-lender?order=SRE-{$bill->id}")->assertNotFound();
    $this->actingAs($this->owner);
    // Only a person at SRE says that the money is here.
    $ask = SettlementAsk::query()->sole();
    $this->post("/admin/money/settlement/{$ask->id}/yes", ['reference' => 'PC-1'])->assertNotFound();
    $this->actingAs($this->hq)->get('/admin/money')->assertInertia(fn ($page) => $page->has('settlement.asks', 1));
    $this->post("/admin/money/settlement/{$ask->id}/yes", ['reference' => ''])->assertSessionHasErrors('reference');
    $this->post("/admin/money/settlement/{$ask->id}/yes", ['reference' => 'PC-1'])->assertSessionHasNoErrors();
    expect($bill->refresh())->status->toBe('paid')->paid_with->toBe('Property.Credit, at settlement')->and($bill->number)->not->toBeNull()->and($this->home->refresh()->status->value)->toBeIn(['active', 'early_access']);
    $this->post("/admin/money/settlement/{$ask->id}/yes", ['reference' => 'PC-2'])->assertSessionHasErrors();
    // Sold on day 10: the unused days go to the lender, never to a card.
    $this->travel(10)->days();
    app(Listings::class)->save($this->home->refresh(), ['status' => Status::Sold], null);
    $refund = Refund::query()->sole();
    expect($refund->amount)->toBe(18500)->and($refund->status)->toBe('waiting');
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'refunds'));
    $this->get('/admin/money')->assertInertia(fn ($page) => $page->has('settlement.back', 1));
    $this->post("/admin/money/settlement/sent/{$refund->id}")->assertSessionHasNoErrors();
    expect($refund->refresh()->status)->toBe('done');
});

it('lets them pay by card after a no', function (): void {
    $product = ($this->sell)('extended_sale', 50);
    $till = app(Till::class);
    $order = [new Order($product->id, $this->home->id, '1 Bay Road', 500000)];
    $till->buy($this->owner, null, $order, '/publish', settlement: true);
    // A lender pays once, so all of it.
    expect(Bill::query()->sole()->total)->toBe(100000);
    $this->actingAs($this->hq)->post('/admin/money/settlement/'.SettlementAsk::query()->sole()->id.'/no', ['reason' => 'They did not say why.'])->assertSessionHasNoErrors();
    expect(Bill::query()->sole()->status)->toBe('cancelled')->and(SettlementAsk::query()->sole()->status)->toBe('no')->and(FeePlan::query()->count())->toBe(0);
    // The reason stands on the page of invoices, where they look first.
    $this->actingAs($this->owner)->get('/billing')->assertInertia(fn ($page) => $page->has('refused', 1)->where('refused.0.reason', 'They did not say why.'));
    $till->buy($this->owner, null, $order, '/publish', settlement: true);
    $till->buy($this->owner, null, $order, '/publish', settlement: true);
    // Asked again: the older order is closed, so nobody pays twice.
    expect(SettlementAsk::query()->orderBy('id')->pluck('status')->all())->toBe(['no', 'gone', 'asked'])->and(Bill::query()->where('status', 'lender')->count())->toBe(1);
});

it('is not there while the switch is off or the link is empty', function (): void {
    $product = ($this->sell)('phased_release', 100);
    app(Settings::class)->set('billing.lender-link', null, 'test');
    $buy = fn () => app(Till::class)->buy($this->owner, null, [new Order($product->id, $this->home->id, '1 Bay Road', 500000)], '/publish', settlement: true);
    expect($buy)->toThrow(ValidationException::class);
    app(Settings::class)->set('billing.lender-link', 'https://lender.example.test/apply', 'test');
    app(Features::class)->change('billing.settlement', Audience::Off, 'test');
    expect($buy)->toThrow(ValidationException::class);
});
