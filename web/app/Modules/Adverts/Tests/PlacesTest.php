<?php

declare(strict_types=1);

namespace App\Modules\Adverts\Tests;

use App\Models\User;
use App\Modules\Adverts\Advert;
use App\Modules\Billing\Product;
use App\Modules\Billing\Rule;
use App\Modules\Listings\Listing;
use App\Platform\Http\Middleware\EnsureRecentSignIn;

beforeEach(function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->boss = User::factory()->create(['is_staff' => true]);
    $this->spot = Product::query()->create(['kind' => 'advert', 'name' => 'Under the photos', 'rule' => (new Rule(days: 30, spot: 1))->toArray(), 'is_on' => true]);
    $this->spot->prices()->create(['starts_on' => Product::today()->subDays(3)->toDateString(), 'rows' => [['amount' => 9000], ['postcode' => '3000', 'amount' => 20000]]]);
    $this->spot->prices()->create(['starts_on' => Product::today()->addDays(10)->toDateString(), 'rows' => [['amount' => 10000]]]);
    $this->home = fn (string $postcode, string $suburb): Listing => Listing::query()->create(['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street' => 'Bay Road', 'suburb' => $suburb, 'state' => 'VIC', 'postcode' => $postcode, 'price' => 640000]);
});

it('shows what each postcode earns and where places are empty', function (): void {
    foreach (['3220', '3220', '3000'] as $code) {
        ($this->home)($code, $code === '3000' ? 'Melbourne' : 'Geelong');
    }
    $live = ['spot' => 1, 'postcode' => '3000', 'category' => 'Cleaning', 'business' => 'Bright Clean', 'title' => 'Clean', 'status' => 'live', 'starts_on' => today(), 'ends_on' => today()->addDays(9), 'paid' => 20000];
    Advert::query()->create($live);
    // Money that went back is not income.
    Advert::query()->create([...$live, 'status' => 'refused']);
    $this->actingAs($this->boss)->get('/admin/adverts/places')->assertInertia(fn ($page) => $page->where('rows.0.postcode', '3220')->where('rows.0.empty', 12)->where('rows.0.places.0.price', 9000)->where('rows.1.places.0', ['spot' => 1, 'taken' => 1, 'price' => 20000, 'own' => true])->where('numbers.income', 20000)->where('numbers.none', 1));
    $this->get('/admin/adverts/places?search=melb')->assertInertia(fn ($page) => $page->has('rows', 1));
});

it('changes the price of one postcode, now and in the plan', function (): void {
    $this->actingAs($this->boss)->put('/admin/adverts/places', ['spot' => 1, 'postcode' => '3220', 'price' => 150])->assertSessionHasNoErrors();
    $prices = $this->spot->refresh()->load('prices')->prices->sortBy('starts_on')->values();
    expect($prices->map(fn ($one): ?int => $one->forPostcode('3220'))->all())->toBe([9000, 15000, 15000])->and($prices[1]->forPostcode('3000'))->toBe(20000)->and($prices[2]->forPostcode())->toBe(10000);
    $this->put('/admin/adverts/places', ['spot' => 1, 'postcode' => '3220', 'price' => null]);
    expect($this->spot->refresh()->price()?->forPostcode('3220'))->toBe(9000);
    $this->put('/admin/adverts/places', ['spot' => 1, 'postcode' => null, 'price' => null])->assertSessionHasErrors('price');
    $sam = User::factory()->create(['is_staff' => true, 'staff_areas' => ['adverts']]);
    $this->actingAs($sam)->put('/admin/adverts/places', ['spot' => 1, 'postcode' => '3220', 'price' => 1])->assertForbidden();
    $this->get('/admin/adverts/places')->assertInertia(fn ($page) => $page->where('mayPrice', false));
});
