<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Book;
use App\Modules\Billing\Campaign;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Billing\FeePart;
use App\Modules\Billing\FeePlan;
use App\Modules\Billing\Kind;
use App\Modules\Billing\PriceTable;
use App\Modules\Billing\Product;
use App\Modules\Billing\Rule;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Sellers\Seller;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/*
 * Wes, 27 December 2026: an owner who paid SRE has 12 months, with any agent, until the home is sold.
 * A package that an agent paid ends when the agent takes the home off.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Australia/Melbourne'));
    Mail::fake();
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    Http::fake(fn ($request) => Http::response(['id' => 'x_'.fake()->unique()->numerify('####'), 'url' => 'https://checkout.stripe.com/x']));
    app(Settings::class)->set('billing.seller-name', 'Sample Seller Pty Ltd', 'test');
    app(Settings::class)->set('billing.seller-abn', '51824753556', 'test');

    foreach (['billing.on', 'billing.packages', 'module.sellers'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->agency = function (string $name): User {
        $user = User::factory()->create(['name' => "{$name} Agent"]);
        $agency = Agency::query()->create(['name' => $name, 'owner_id' => $user->id]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, Role::Agency, $agency, 'active')->id])->save();

        return $user;
    };
    $this->ida = ($this->agency)('Bay');
    $this->tom = ($this->agency)('River');
    $this->ann = User::factory()->create(['name' => 'Ann Archer', 'email' => 'ann@example.test']);
    $this->ann->forceFill(['last_role' => (string) app(People::class)->add($this->ann, Role::Seller, null, 'active')->id])->save();
    $this->sell = function (string $campaign, bool $endsFree = false, int $first = 50): Product {
        $product = Product::query()->create(['kind' => Kind::Listing, 'name' => Campaign::from($campaign)->label(), 'is_on' => true, 'rule' => (new Rule(Campaign::from($campaign), $first, 20, endsFree: $endsFree))->toArray()]);
        $product->prices()->create(['starts_on' => '2027-01-01', 'rows' => PriceTable::read("500000\t800\n1000000\t1200", $product)]);

        return $product;
    };
    $this->home = fn (User $agent, array $with = []): Listing => tap(Listing::query()->create(['agency_id' => Agency::query()->where('owner_id', $agent->id)->value('id'), 'agent_id' => $agent->id, 'external_id' => fake()->unique()->numerify('E####'), 'crm_status' => 'active', 'kind' => 'residential', 'category' => 'House', 'street_number' => '12', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000, 'status' => 'draft', 'beds' => 3, 'baths' => 2, 'headline' => 'A home by the bay', 'description' => str_repeat('A calm home near the water. ', 8), ...$with]), fn (Listing $one) => $one->media()->create(['kind' => 'photo', 'source' => 'x', 'source_key' => 'k', 'position' => 0, 'status' => 'ready']));
    $this->owns = fn (Listing $home, ?User $who = null) => Seller::query()->create(['listing_id' => $home->id, 'user_id' => ($who ?? $this->ann)->id, 'status' => 'active']);
    $this->pay = function (User $who, Listing $home, string $campaign): Bill {
        $this->actingAs($who)->post('/publish', ['homes' => [$home->id], 'campaign' => $campaign], ['X-Inertia' => 'true'])->assertStatus(409);
        $bill = Bill::query()->latest('id')->firstOrFail();
        app(Book::class)->settle($bill->id, ['id' => "pi_{$bill->id}", 'amount_received' => $bill->total, 'currency' => 'aud', 'setup_future_usage' => 'off_session', 'payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']]]);

        return $bill->refresh();
    };
    // The owner pays for a home that Ida sells.
    $this->owned = function (string $campaign, bool $endsFree = false, int $first = 50): Listing {
        ($this->sell)($campaign, $endsFree, $first);
        $home = ($this->home)($this->ida, ['pay_by' => $this->ann->id]);
        ($this->owns)($home);
        ($this->pay)($this->ann, $home, $campaign);

        return $home->refresh();
    };
    $this->move = fn (Listing $home, Status $to) => app(Listings::class)->move($home->refresh(), $to, null);
    $this->day = fn (string $day) => tap($this->travelTo(CarbonImmutable::parse("{$day} 09:00", 'Australia/Melbourne')), fn () => $this->artisan('billing:packages'));
    $this->subjects = fn (): array => Mail::queued(LetterMail::class)->map(fn (LetterMail $mail): string => $mail->letter->subject)->values()->all();
});

it('gives an owner 12 months from the day they paid', function (): void {
    $home = ($this->owned)('extended_sale');
    expect($home->status)->toBe(Status::Active)->and(app(PackageLife::class)->of([$home->id])[$home->id])->toMatchArray(['name' => 'Extended Sale', 'byOwner' => true, 'until' => '2028-01-20']);
});

it('lets the owner pause and come back as often as they like, with every package', function (string $campaign, bool $endsFree): void {
    $home = ($this->owned)($campaign, $endsFree);

    foreach (['2027-03-01', '2027-06-01', '2027-11-01'] as $day) {
        ($this->day)($day);
        ($this->move)($home, Status::OffMarket);
        ($this->day)(CarbonImmutable::parse($day)->addDays(20)->toDateString());
        ($this->move)($home, Status::Active);
    }

    $plan = FeePlan::query()->sole();
    expect($home->refresh()->package)->not->toBeNull()->and(Bill::query()->where('user_id', $this->ann->id)->count())->toBe(1)
        // First payment and everything after it is never more than the one fee.
        ->and(40000 + (int) $plan->parts()->where('status', '<>', 'dropped')->sum('amount'))->toBeLessThanOrEqual(80000);
})->with([['extended_sale', false], ['extended_sale', true], ['accelerated', false], ['accelerated', true], ['phased_release', false], ['phased_release', true]]);

it('takes a paid package to another agent, for nothing', function (): void {
    $old = ($this->owned)('extended_sale', first: 100);
    ($this->move)($old, Status::Withdrawn);
    // Written another way by the other CRM. It is the same home.
    $new = ($this->home)($this->tom, ['street' => 'bay rd', 'price' => 1200000]);
    $this->actingAs($this->tom)->get('/publish')->assertInertia(fn ($page) => $page->where('homes.0.paid', null));
    $this->post("/publish/{$new->id}/again")->assertSessionHasErrors('order');
    ($this->owns)($new);
    $this->get('/publish')->assertInertia(fn ($page) => $page->where('homes.0.paid.name', 'Extended Sale')->where('homes.0.paid.until', '2028-01-20')->where('homes.0.paid.mine', false));
    // Nobody pays twice, also not by mistake.
    $this->post('/publish', ['homes' => [$new->id], 'campaign' => 'extended_sale'])->assertSessionHasErrors('order');
    $this->post("/publish/{$new->id}/again")->assertSessionHasNoErrors()->assertRedirect("/listings/{$new->id}");
    expect($new->refresh()->status)->toBe(Status::Active)->and($old->refresh()->package)->toBeNull()->and(Bill::query()->count())->toBe(1)->and(FeePlan::query()->sole()->listing_id)->toBe($new->id)
        ->and(($this->subjects)())->toContain('Your home is for sale again')->and(DB::table('audit_log')->where('action', 'package.used-again')->count())->toBe(1);
    // The money goes with the home, so a gift to a group still sees it.
    expect(app(Receipts::class)->forHome($new->id))->toBeGreaterThan(0)->and(app(Receipts::class)->forHome($old->id))->toBe(0);
    // The first agent cannot come back on it.
    expect(fn () => ($this->move)($old, Status::Active))->toThrow(ValidationException::class, 'Choose a package first.');
});

it('asks the owner when a part is still to pay', function (): void {
    $old = ($this->owned)('extended_sale', true);
    ($this->move)($old, Status::Withdrawn);
    $new = ($this->home)($this->tom);
    ($this->owns)($new);
    $this->actingAs($this->tom)->post("/publish/{$new->id}/again")->assertSessionHasErrors(['order' => 'The owner still pays a part of this package, so the owner presses this. Use “Ask the owner to pay” on the page of the home.']);
    $new->update(['pay_by' => $this->ann->id]);
    $this->actingAs($this->ann)->get('/publish')->assertInertia(fn ($page) => $page->where('homes.0.paid.mine', true)->where('homes.0.paid.rest', 40000));
    $this->post("/publish/{$new->id}/again")->assertSessionHasNoErrors()->assertRedirect('/sell');
    expect($new->refresh()->status)->toBe(Status::Active)->and((int) FeePlan::query()->sole()->parts()->where('status', 'waiting')->sum('amount'))->toBe(40000);
});

it('is only for this home and this owner', function (): void {
    $old = ($this->owned)('extended_sale', first: 100);
    $other = User::factory()->create();
    $same = ($this->home)($this->tom);
    ($this->owns)($same);
    // Still for sale with the first agent.
    $this->actingAs($this->tom)->post("/publish/{$same->id}/again")->assertSessionHasErrors('order');
    ($this->move)($old, Status::Withdrawn);
    $next = ($this->home)($this->tom, ['street_number' => '14']);
    ($this->owns)($next);
    $this->post("/publish/{$next->id}/again")->assertSessionHasErrors('order');
    $sold = ($this->home)($this->tom, ['external_id' => 'NEWOWNER']);
    ($this->owns)($sold, $other);
    $this->post("/publish/{$sold->id}/again")->assertSessionHasErrors('order');
    $this->actingAs($this->ida)->post("/publish/{$same->id}/again")->assertNotFound();
});

it('is used up when the home is sold', function (): void {
    $old = ($this->owned)('extended_sale', first: 100);
    ($this->move)($old, Status::Sold);
    $new = ($this->home)($this->tom);
    ($this->owns)($new);
    $this->actingAs($this->tom)->post("/publish/{$new->id}/again")->assertSessionHasErrors('order');
    expect(FeePlan::query()->sole()->status)->toBe('done');
});

it('says when the 12 months end, and then takes the home off', function (): void {
    $home = ($this->owned)('extended_sale', first: 100);
    ($this->day)('2027-12-01');
    expect(($this->subjects)())->not->toContain('Your package ends in 30 days');
    ($this->day)('2027-12-21');
    ($this->day)('2027-12-22');
    ($this->day)('2028-01-13');
    ($this->day)('2028-01-14');
    expect(array_values(array_filter(($this->subjects)(), fn (string $one): bool => str_starts_with($one, 'Your package ends'))))->toBe(['Your package ends in 30 days', 'Your package ends in 7 days']);
    ($this->day)('2028-01-20');
    expect($home->refresh()->status)->toBe(Status::Active);
    ($this->day)('2028-01-21');
    expect($home->refresh()->status)->toBe(Status::OffMarket)->and($home->package)->toBeNull()->and(($this->subjects)())->toContain('Your package has ended');
    // A new package brings it back.
    $home->update(['pay_by' => $this->ann->id]);
    $this->actingAs($this->ann)->get("/publish?homes={$home->id}")->assertInertia(fn ($page) => $page->has('homes', 1)->where('homes.0.paid', null));
    ($this->pay)($this->ann, $home, 'extended_sale');
    expect($home->refresh()->status)->toBe(Status::Active)->and(FeePlan::query()->where('status', 'running')->count())->toBe(1);
});

it('does not disturb a sale that is nearly done', function (): void {
    $home = ($this->owned)('extended_sale', first: 100);
    ($this->move)($home, Status::UnderOffer);
    ($this->day)('2028-02-01');
    expect($home->refresh()->status)->toBe(Status::UnderOffer);
    ($this->move)($home, Status::Active);
    ($this->day)('2028-02-02');
    expect($home->refresh()->status)->toBe(Status::OffMarket);
});

it('ends the package of an agent who takes the home off, after a day for mistakes', function (Status $off): void {
    ($this->sell)('extended_sale', true);
    $home = ($this->home)($this->ida);
    ($this->pay)($this->ida, $home, 'extended_sale');
    expect(app(PackageLife::class)->of([$home->id])[$home->id])->toMatchArray(['byOwner' => false, 'until' => null, 'days' => 1]);
    // A mistake, put right the next day.
    ($this->move)($home, $off);
    expect(($this->subjects)())->toContain('You took a home off the market');
    ($this->day)('2027-01-21');
    ($this->move)($home, Status::Active);
    ($this->day)('2027-01-25');
    expect($home->refresh()->package)->not->toBeNull();
    // This time they mean it.
    ($this->move)($home, $off);
    ($this->day)('2027-01-26');
    expect($home->refresh()->package)->not->toBeNull();
    ($this->day)('2027-01-27');
    expect($home->refresh()->package)->toBeNull()->and($home->status)->toBe($off)->and(fn () => ($this->move)($home, Status::Active))->toThrow(ValidationException::class, 'Choose a package first.');
    ($this->pay)($this->ida, $home, 'extended_sale');
    expect($home->refresh()->status)->toBe(Status::Active)->and(Bill::query()->where('status', 'paid')->count())->toBe(2)
        // The rest of the first package does not come back beside the new one.
        ->and((int) FeePart::query()->where('status', 'waiting')->sum('amount'))->toBe(40000);
})->with([Status::Withdrawn, Status::OffMarket]);

it('never lets the owner use what an agent paid', function (): void {
    ($this->sell)('extended_sale', first: 100);
    $home = ($this->home)($this->ida);
    ($this->owns)($home);
    ($this->pay)($this->ida, $home, 'extended_sale');
    ($this->move)($home, Status::Withdrawn);
    $new = ($this->home)($this->tom);
    ($this->owns)($new);
    $this->actingAs($this->tom)->post("/publish/{$new->id}/again")->assertSessionHasErrors('order');
});

it('waits as a draft when the CRM sends such a home again', function (): void {
    ($this->sell)('extended_sale', true);
    $send = fn (string $status, string $time) => app(ListingIntake::class)->receive(new IncomingListing(Agency::query()->where('owner_id', $this->ida->id)->value('id'), 'E77', CarbonImmutable::parse($time), $time, ['kind' => 'residential', 'category' => 'House', 'is_rental' => false, 'street_number' => '3', 'street' => 'Hill Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000, 'beds' => 3, 'baths' => 2, 'headline' => 'Light and space', 'description' => 'A sunny home near the park with three bedrooms, two bathrooms, a new kitchen, a garden, a shed and a garage for one car.', 'status' => $status], [['kind' => 'photo', 'url' => 'https://93.184.216.34/1.jpg', 'version' => '1']], null, [], true, 'crm-1'));
    $send('active', '2027-01-19 09:00');
    DB::table('listing_media')->update(['status' => 'ready']);
    $home = Listing::query()->sole();
    ($this->pay)($this->ida, $home, 'extended_sale');
    $send('withdrawn', '2027-01-20 11:00');
    ($this->day)('2027-01-22');
    $send('active', '2027-01-22 11:00');
    expect($home->refresh()->status)->toBe(Status::Draft)->and($home->package)->toBeNull();
    $this->actingAs($this->ida)->get('/publish')->assertInertia(fn ($page) => $page->has('homes', 1));
});

it('cannot use a package that was paid back', function (): void {
    $old = ($this->owned)('extended_sale', first: 100);
    ($this->move)($old, Status::Withdrawn);
    Bill::query()->update(['refunded' => 80000]);
    $new = ($this->home)($this->tom);
    ($this->owns)($new);
    $this->actingAs($this->tom)->post("/publish/{$new->id}/again")->assertSessionHasErrors('order');
});

it('opens the packages when a ready home has none, in place of saying no', function (): void {
    ($this->sell)('extended_sale');
    $home = Listing::query()->create(['agency_id' => Agency::query()->where('owner_id', $this->ida->id)->value('id'), 'agent_id' => $this->ida->id, 'kind' => 'residential', 'category' => 'House', 'street_number' => '12', 'street' => 'Sample Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'beds' => 4, 'baths' => 2, 'land_m2' => 600, 'price' => 865000, 'headline' => 'A home', 'description' => str_repeat('good words here ', 10)]);

    // Not ready yet: it says what is missing.
    $this->actingAs($this->ida)->post("/listings/{$home->id}/status", ['status' => 'active'])->assertSessionHasErrors('status');
    $home->media()->createMany(array_map(fn (string $key): array => ['kind' => 'photo', 'source' => 'x', 'source_key' => str_repeat($key, 64), 'status' => 'ready'], ['a', 'b', 'c']));
    $this->post("/listings/{$home->id}/status", ['status' => 'active'])->assertSessionHasNoErrors()->assertRedirect("/publish?homes={$home->id}");

    expect($home->refresh()->status)->toBe(Status::Draft);
});
