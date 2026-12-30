<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Checkout;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Product;
use App\Modules\People\People;
use App\Modules\Rewards\Terms;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Australia/Melbourne'));
    $this->hq = User::factory()->create(['is_staff' => true]);
    $this->hq->forceFill(['last_role' => (string) app(People::class)->add($this->hq, Role::Admin, null, 'active')->id])->save();
    $this->actingAs($this->hq)->withoutMiddleware(EnsureRecentSignIn::class);
    $this->form = fn (array $with = []): array => ['name' => 'Early Access, monthly', 'summary' => null, 'points' => "One\nTwo", 'on' => true, 'days' => 30, 'price' => '19.95', 'founding' => null, 'founding_until' => null, 'kinds' => [], 'types' => [], 'until' => null, 'payout' => 50, 'admin' => 80, 'levels' => [65, 12, 8, 6, 5, 4], ...$with];
});

it('keeps an Early Access plan with a founding price, and the standard price comes by itself', function (): void {
    $this->get('/admin/packages/plan/early/new')->assertOk()->assertInertia(fn ($page) => $page->component('billing/plan-form')->where('plan', null)->where('kind', 'early'));
    $this->post('/admin/packages/plan/early', ($this->form)(['founding' => 9.95, 'founding_until' => '2027-02-10']))->assertSessionHasNoErrors()->assertRedirect('/admin/packages?show=early');
    $one = Product::query()->with('prices')->sole();
    $price = fn (): ?int => Product::query()->with('prices')->sole()->price()?->forPostcode();
    expect($one->is_on)->toBeTrue()->and($one->rules()->days)->toBe(30)->and($one->rules()->split)->toBeNull()->and($price())->toBe(995);
    $this->get("/admin/packages/plan/{$one->id}")->assertInertia(fn ($page) => $page->where('plan.price', 19.95)->where('plan.founding', 9.95)->where('plan.foundingUntil', '2027-02-10'));

    // Saved again without a change: no second price.
    $this->put("/admin/packages/plan/{$one->id}", ($this->form)(['name' => 'Monthly', 'founding' => 9.95, 'founding_until' => '2027-02-10', 'on' => false]))->assertSessionHasNoErrors();
    expect($one->refresh()->prices()->count())->toBe(2)->and($one->name)->toBe('Monthly')->and($one->is_on)->toBeFalse();
    $this->travelTo(CarbonImmutable::parse('2027-02-11 00:10', 'Australia/Melbourne'));
    expect($price())->toBe(1995);
});

it('keeps an offer plan with its payout, its homes and its last day', function (): void {
    $this->post('/admin/packages/plan/offers', ($this->form)(['name' => 'Make an Offer, Residential', 'days' => 365, 'price' => 100, 'kinds' => ['residential'], 'types' => ['House', 'Unit'], 'until' => '2027-01-31T17:00']))->assertSessionHasNoErrors();
    $one = Product::query()->sole();
    expect($one->rules()->split)->toBe(['admin' => 8000, 'levels' => [6500, 1200, 800, 600, 500, 400], 'social' => 10000, 'raise' => 0, 'payout' => 5000])->and($one->rules()->types)->toBe(['House', 'Unit']);
    $this->get("/admin/packages/plan/{$one->id}")->assertInertia(fn ($page) => $page->where('plan.until', '2027-01-31T17:00')->where('split.payout', '50')->where('split.levels.0', '65'));

    // Half of the price is for the network, and a fifth of that for the levels: 10% in all.
    $terms = Terms::from(['shares' => ['sre' => 10000], 'release' => 'paid'])->forPackage('whole', $one->rules()->split);
    expect($terms->parts(9091, 10000))->toBe(['sre' => 8091, 'introducer' => 650, 'second' => 120, 'third' => 80, 'fourth' => 60, 'fifth' => 50, 'sixth' => 40]);

    expect(app(Checkout::class)->shelf('offers'))->toHaveCount(1);
    $this->travelTo(CarbonImmutable::parse('2027-01-31 17:01', 'Australia/Melbourne'));
    expect(app(Checkout::class)->shelf('offers'))->toBe([]);
});

it('says what is wrong, at the right field', function (string $kind, array $with, string $field): void {
    Product::query()->create(['kind' => Kind::from($kind), 'name' => 'Taken', 'rule' => ['days' => 30]]);
    $this->post("/admin/packages/plan/{$kind}", ($this->form)($with))->assertSessionHasErrors($field);
    expect(Product::query()->count())->toBe(1);
})->with([
    'no name' => ['early', ['name' => ''], 'name'], 'a name twice' => ['offers', ['name' => 'Taken'], 'name'], 'no days' => ['early', ['days' => ''], 'days'], 'too many days' => ['early', ['days' => 366], 'days'], 'no price' => ['early', ['price' => ''], 'price'], 'a free Early Access' => ['early', ['price' => 0], 'price'], 'words as a price' => ['offers', ['price' => 'ten'], 'price'],
    'a founding price that is higher' => ['early', ['founding' => 25, 'founding_until' => '2027-02-10'], 'founding'], 'no last day' => ['early', ['founding' => 9], 'founding_until'], 'only a last day' => ['early', ['founding_until' => '2027-02-10'], 'founding'], 'a last day that is over' => ['early', ['founding' => 9, 'founding_until' => '2027-01-19'], 'founding_until'],
    'an end that is over' => ['offers', ['until' => '2027-01-20T09:59'], 'until'], 'more than all' => ['offers', ['levels' => [65, 12, 8, 6, 5, 5]], 'levels'], 'a gap' => ['offers', ['levels' => [65, 0, 8, 0, 0, 0]], 'levels.2'], 'a payout above 100' => ['offers', ['payout' => 101], 'payout'], 'a subtype that nobody knows' => ['offers', ['types' => ['Castle']], 'types.0'],
]);

it('is only for the money team, and only for these two kinds', function (): void {
    $home = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Sale', 'rule' => ['campaign' => 'extended_sale']]);
    $this->get("/admin/packages/plan/{$home->id}")->assertNotFound();
    $this->get('/admin/packages/plan/listing/new')->assertNotFound();
    $this->actingAs(User::factory()->create())->get('/admin/packages/plan/early/new')->assertNotFound();
});
