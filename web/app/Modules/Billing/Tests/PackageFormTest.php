<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Campaign;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Product;
use App\Modules\Billing\PublishController;
use App\Modules\People\People;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Australia/Melbourne'));
    $this->hq = User::factory()->create(['is_staff' => true]);
    $this->hq->forceFill(['last_role' => (string) app(People::class)->add($this->hq, Role::Admin, null, 'active')->id])->save();
    $this->actingAs($this->hq)->withoutMiddleware(EnsureRecentSignIn::class);
    $this->form = fn (array $with = []): array => [
        'name' => 'Extended Sale', 'summary' => 'Half now', 'points' => "One\nTwo", 'for' => 'agent', 'kinds' => ['residential'], 'campaign' => 'extended_sale', 'start' => 50, 'days' => null, 'credits' => 0, 'gift' => null, 'endsFree' => false, 'way' => 'percent', 'starts_on' => '2027-01-20',
        'rows' => [['intro' => '0.128', 'social' => '0.128', 'upto' => 350000], ['intro' => '0.137', 'social' => '0.137', 'upto' => 300000]], 'admin' => 80, 'levels' => [65, 12, 8, 6, 5, 4], 'social' => 20, 'raise' => 50, ...$with,
    ];
});

it('adds a package with tiers and its own percentages, and shows them again', function (): void {
    $this->get('/admin/packages/home/new')->assertOk()->assertInertia(fn ($page) => $page->where('product', null)->where('split.levels', ['65', '12', '8', '6', '5', '4'])->where('split.admin', '80'));
    $this->post('/admin/packages/home', ($this->form)(['levels' => [60, 12, 8, 6, 5, 4]]))->assertSessionHasNoErrors()->assertRedirect('/admin/packages?show=homes');
    $one = Product::query()->sole();
    // Not on sale before somebody says so. The rows stand in order.
    expect($one->is_on)->toBeFalse()->and($one->rule['split'])->toMatchArray(['admin' => 8000, 'levels' => [6000, 1200, 800, 600, 500, 400], 'social' => 2000, 'raise' => 5000])
        ->and(array_column($one->price()->rows, 'upto'))->toBe([300000, 350000])->and($one->price()->forHome(250000, Campaign::ExtendedSale))->toBe(82200)->and($one->rules()->first(82200))->toBe(41100);

    $this->get("/admin/packages/home/{$one->id}")->assertInertia(fn ($page) => $page->where('product.name', 'Extended Sale')->where('product.start', 50)->has('product.rows', 2)->where('split.levels.0', '60')->where('own', true));
    // The same prices make no second price. New ones do, and the old one stays in the list.
    $this->put("/admin/packages/home/{$one->id}", ($this->form)(['name' => 'Extended']))->assertSessionHasNoErrors();
    expect($one->refresh()->name)->toBe('Extended')->and($one->prices()->count())->toBe(1);
    $this->put("/admin/packages/home/{$one->id}", ($this->form)(['way' => 'fee', 'rows' => [['upto' => 300000, 'fee' => '600']], 'starts_on' => '2027-02-01']))->assertSessionHasNoErrors();
    expect($one->prices()->count())->toBe(2)->and($one->refresh()->load('prices')->price()->rows)->toHaveCount(2);
});

it('saves Basic as so many percent less than the normal package, and follows its price', function (): void {
    $this->post('/admin/packages/home', ($this->form)(['way' => 'fee', 'for' => 'agent', 'rows' => [['upto' => 300000, 'fee' => '600'], ['upto' => 700000, 'fee' => '1000']]]))->assertSessionHasNoErrors();
    Product::query()->sole()->update(['is_on' => true]);
    $basic = ($this->form)(['name' => 'Basic', 'campaign' => 'basic', 'for' => null, 'kinds' => [], 'start' => 50, 'way' => 'less', 'less' => 60, 'rows' => []]);
    $this->post('/admin/packages/home', [...$basic, 'less' => 96])->assertSessionHasErrors('less');
    $this->post('/admin/packages/home', [...$basic, 'way' => 'fee'])->assertSessionHasErrors('way');
    $this->post('/admin/packages/home', $basic)->assertSessionHasNoErrors();
    $one = fn (): Product => Product::query()->where('name', 'Basic')->sole();
    expect($one()->rules()->first)->toBe(100)->and($one()->price()->forHome(250000, Campaign::Basic))->toBe(24000)->and($one()->price()->forHome(600000, Campaign::Basic))->toBe(40000);
    $this->get("/admin/packages/home/{$one()->id}")->assertInertia(fn ($page) => $page->where('product.rows.0.less', 60)->where('normal.rows.0.cents', 60000)->where('normal.name', 'Extended Sale'));
    $this->put("/admin/packages/home/{$one()->id}", [...$basic, 'less' => 50])->assertSessionHasNoErrors();
    expect($one()->price()->forHome(600000, Campaign::Basic))->toBe(50000);
    Product::query()->where('name', 'Extended Sale')->sole()->prices()->create(['starts_on' => '2027-01-20', 'rows' => [['upto' => 700000, 'amount' => 120000]]]);
    expect($one()->price()->forHome(600000, Campaign::Basic))->toBe(60000);
    $this->post("/admin/packages/{$one()->id}/prices", ['starts_on' => '2027-01-20', 'table' => '300000 1'])->assertConflict();
});

it('reads the rent of a shop by the year, and of a home by the week', function (string $kind, int $typed, int $week, int $cents): void {
    $this->post('/admin/packages/home', ($this->form)(['name' => 'Extended Rent', 'campaign' => 'extended_rent', 'kinds' => [$kind], 'way' => 'fee', 'rows' => [['upto' => $typed, 'fee' => '200'], ['upto' => $typed * 2, 'fee' => '300']]]))->assertSessionHasNoErrors();
    $one = Product::query()->sole();
    expect($one->price()->forHome($week, Campaign::ExtendedRent))->toBe($cents);
    $this->get("/admin/packages/home/{$one->id}")->assertInertia(fn ($page) => $page->where($kind === 'commercial' ? 'product.rows.0.year' : 'product.rows.0.upto', $typed));
})->with([['commercial', 52000, 1000, 20000], ['commercial', 52000, 1001, 30000], ['commercial', 60000, 1154, 20000], ['residential', 1000, 1000, 20000], ['residential', 1000, 1001, 30000]]);

it('keeps the start fee of a package by the day as the part that never goes back', function (): void {
    $this->post('/admin/packages/home', ($this->form)(['campaign' => 'phased_release', 'start' => 50, 'days' => 25]))->assertSessionHasNoErrors();
    expect(Product::query()->sole()->rules())->toMatchObject(['first' => 100, 'open' => 50, 'days' => 25])->and(Product::query()->sole()->rules()->byRate())->toBeTrue();
});

it('says what is wrong, at the right field', function (array $with, string $field): void {
    $this->post('/admin/packages/home', ($this->form)($with))->assertSessionHasErrors($field);
    expect(Product::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ''], 'name'], 'no type' => [['campaign' => ''], 'campaign'], 'no start fee' => [['start' => ''], 'start'], 'too much start fee' => [['start' => 101], 'start'], 'nothing left for the days' => [['campaign' => 'accelerated', 'start' => 100, 'days' => 25], 'start'], 'no days' => [['campaign' => 'accelerated'], 'days'],
    'no rows' => [['rows' => []], 'rows'], 'an empty cell' => [['rows' => [['intro' => '', 'social' => '0.1', 'upto' => 300000]]], 'rows.0.intro'], 'the same amount twice' => [['rows' => [['intro' => 1, 'social' => 1, 'upto' => 300000], ['intro' => 1, 'social' => 1, 'upto' => 300000]]], 'rows.0.upto'], 'nothing to pay' => [['rows' => [['intro' => 0, 'social' => 0, 'upto' => 300000]]], 'rows.0.intro'], 'no fee' => [['way' => 'fee', 'rows' => [['upto' => 300000, 'fee' => '']]], 'rows.0.fee'],
    'more than all' => [['levels' => [65, 12, 8, 6, 5, 5]], 'levels'], 'a gap' => [['levels' => [65, 0, 8, 0, 0, 0]], 'levels.2'], 'five levels' => [['levels' => [65, 12, 8, 6, 5]], 'levels'], 'words' => [['admin' => 'eighty'], 'admin'], 'a price in the past' => [['starts_on' => '2027-01-19'], 'starts_on'], 'an unknown buyer' => [['for' => 'bank'], 'for'], 'nobody to pay' => [['for' => null], 'for'], 'no listing type' => [['kinds' => []], 'kinds'],
]);

it('sells a package only to the one it is for, and that one wins over the one for both', function (): void {
    $make = fn (string $name, ?string $for): Product => Product::query()->create(['kind' => Kind::Listing, 'name' => $name, 'is_on' => true, 'rule' => ['campaign' => 'extended_sale', 'first' => 50, 'for' => $for]]);
    $make('For both', null);
    $make('For sellers', 'seller');
    $pick = fn (?string $for): ?string => PublishController::pick(Product::query()->get(), Campaign::ExtendedSale, false, 'residential', $for)?->name;
    expect($pick('seller'))->toBe('For sellers')->and($pick('agent'))->toBe('For both');
    Product::query()->where('name', 'For both')->delete();
    expect($pick('agent'))->toBeNull();
});

it('lets a package that was for everybody stay so, and a new one is for one', function (): void {
    $one = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Sale', 'is_on' => true, 'rule' => ['campaign' => 'extended_sale', 'first' => 50]]);
    $this->put("/admin/packages/home/{$one->id}", ($this->form)(['for' => null, 'kinds' => []]))->assertSessionHasNoErrors();
    expect($one->refresh()->rules())->toMatchObject(['for' => null, 'kinds' => []]);
    $this->put("/admin/packages/home/{$one->id}", ($this->form)(['for' => 'seller', 'kinds' => ['rural']]))->assertSessionHasNoErrors();
    $this->put("/admin/packages/home/{$one->id}", ($this->form)(['for' => null, 'kinds' => []]))->assertSessionHasErrors(['for', 'kinds']);
});

it('uses the row of the amount itself, and the next row one dollar above it', function (): void {
    $this->post('/admin/packages/home', ($this->form)(['way' => 'fee', 'rows' => [['upto' => 500000, 'fee' => '800'], ['upto' => 600000, 'fee' => '900'], ['upto' => 450000, 'fee' => '750']]]))->assertSessionHasNoErrors();
    $price = Product::query()->sole()->price();
    expect(array_column($price->rows, 'upto'))->toBe([450000, 500000, 600000])
        ->and($price->forHome(450000, Campaign::ExtendedSale))->toBe(75000)->and($price->forHome(450001, Campaign::ExtendedSale))->toBe(80000)->and($price->forHome(500001, Campaign::ExtendedSale))->toBe(90000);
});

it('is only for the money team', function (): void {
    $this->actingAs(User::factory()->create())->get('/admin/packages/home/new')->assertNotFound();
});

it('lets the owner of land and of a rural home use the packages for homes, when they have none of their own', function (): void {
    $make = fn (string $name, array $kinds): Product => Product::query()->create(['kind' => Kind::Listing, 'name' => $name, 'is_on' => true, 'position' => 1, 'rule' => ['campaign' => 'extended_sale', 'first' => 100, 'for' => 'seller', 'kinds' => $kinds]]);
    Product::query()->delete();
    $make('Homes', ['residential']);
    $make('Shops', ['commercial']);
    $pick = fn (string $kind): ?string => PublishController::pick(Product::query()->get(), Campaign::ExtendedSale, false, $kind, 'seller')?->name;
    expect($pick('land'))->toBe('Homes')->and($pick('rural'))->toBe('Homes')->and($pick('commercial'))->toBe('Shops')->and($pick('business'))->toBe('Shops');
    $make('Land', ['land']);
    expect($pick('land'))->toBe('Land')->and(PublishController::pick(Product::query()->get(), Campaign::ExtendedSale, true, 'land', 'seller'))->toBeNull();
});

it('asks a seller for all of it at the start, also when HQ typed less or the package is for both', function (): void {
    $this->post('/admin/packages/home', ($this->form)(['for' => 'seller', 'start' => '50']))->assertSessionHasNoErrors();
    expect(Product::query()->sole()->rules()->first)->toBe(100);
    Product::query()->delete();
    Product::query()->create(['kind' => Kind::Listing, 'name' => 'Both', 'is_on' => true, 'rule' => ['campaign' => 'extended_sale', 'first' => 50]]);
    $first = fn (string $for): ?int => PublishController::pick(Product::query()->get(), Campaign::ExtendedSale, false, 'residential', $for)?->rules()->first;
    expect($first('seller'))->toBe(100)->and($first('agent'))->toBe(50);
});
