<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Tests;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Product;
use App\Modules\Billing\Rule;
use App\Modules\Boosts\Boost;
use App\Modules\Boosts\Contracts\BoostPrice;
use App\Modules\Boosts\OnListingChanged;
use App\Modules\Boosts\OnPaid;
use App\Modules\Boosts\Pass;
use App\Modules\Boosts\Raises;
use App\Modules\Boosts\Shop;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Modules\Search\Indexer;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-26 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::preventStrayRequests();
    app(Settings::class)->set('billing.account-fee', 0, 'test');
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['boosts.on', 'early.on', 'search.site', 'site.public', 'leads.on', 'inspections.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $make = function (string $name, Role $role, ?Agency $agency = null, bool $isStaff = false): User {
        $user = User::factory()->create(['name' => $name, 'is_staff' => $isStaff]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]);
    $this->mia = $make('Mia Chen', Role::Agent, $this->agency);
    $this->tom = $make('Tom Other', Role::Agent);
    $this->ben = $make('Ben Buyer', Role::Buyer);
    $this->cat = $make('Cat Cole', Role::Buyer);
    $this->staff = $make('Sue Staff', Role::Admin, null, true);
    $this->count = 0;
    $this->home = function (array $with = [], int $daysAgo = 20): Listing {
        $home = Listing::query()->create(['agent_id' => $this->mia->id, 'agency_id' => $this->agency->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => (string) (++$this->count), 'street' => 'Secret Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'beds' => 3, 'published_at' => now()->subDays($daysAgo), ...$with]);
        app(Indexer::class)->refresh($home->id);

        return $home;
    };
    $this->to = fn (Listing $home, Status $to) => app(Listings::class)->save($home->refresh(), ['status' => $to], null);
    $this->paid = fn (string $kind, ?Listing $home, User $by, int $days = 14, int $amount = 25000, int $bill = 1) => app(OnPaid::class)->handle(new RecordedEvent(['name' => 'billing.paid', 'payload' => ['bill' => $bill, 'kind' => $kind, 'agency_id' => null, 'user_id' => $by->id, 'by' => $by->id, 'lines' => [['product' => 1, 'name' => ucfirst($kind), 'subject' => $home?->id, 'amount' => $amount, 'credits' => 0, 'days' => $days, 'early' => false]]]]));
    $this->ids = fn (string $more = ''): array => array_column($this->get("/search?market=buy&places=geelong-vic-3220{$more}")->assertOk()->viewData('page')['props']['homes'], 'id');
    $this->look = fn (Listing $home, int $people, int $daysAgo) => DB::table('listing_views')->updateOrInsert(['listing_id' => $home->id, 'day' => today()->subDays($daysAgo)->toDateString()], ['people' => $people, 'views' => $people]);
    $this->sell = function (Kind $kind, int $days, int $cents, ?string $postcode = null): Product {
        $product = Product::query()->create(['kind' => $kind, 'name' => "{$kind->label()}, {$days} days", 'is_on' => true, 'rule' => (new Rule(days: $days))->toArray()]);
        $product->prices()->create(['starts_on' => '2027-01-01', 'rows' => [array_filter(['postcode' => $postcode, 'amount' => $cents], fn (mixed $one): bool => $one !== null)]]);

        return $product;
    };
    $this->alerts = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->orderBy('id')->pluck('title')->all();
    $this->raise = fn (Listing $home, int $raise, ?int $base, int $bill) => app(OnPaid::class)->handle(new RecordedEvent(['name' => 'billing.paid', 'payload' => ['bill' => $bill, 'kind' => 'boost', 'agency_id' => null, 'user_id' => $this->mia->id, 'by' => $this->mia->id, 'lines' => [['product' => 1, 'name' => 'SNB raise', 'subject' => $home->id, 'amount' => $raise * 125, 'credits' => 0, 'days' => 0, 'early' => false, 'raise' => $raise, 'base' => $base]]]]));
});

it('counts what an agent pays, so the SNB goes up by exactly what was typed', function (int $raise, int $share, int $cents): void {
    expect(Raises::price($raise, $share))->toBe($cents);
    // Never less than was promised, and never a whole dollar more.
    $given = intdiv($cents * $share, 100_000_000);
    expect($given)->toBeGreaterThanOrEqual($raise * 100)->toBeLessThan($raise * 100 + 100);
})->with([[25, 50_000_000, 5000], [25, 80_000_000, 3200], [100, 80_000_000, 12500], [150, 72_727_272, 20700], [33, 80_000_000, 4200], [100000, 50_000_000, 20000000]]);

it('says what a raise costs before there is a listing', function (): void {
    app(Features::class)->change('billing.on', Audience::Everyone, 'test');
    $this->mock(BonusPlan::class)->shouldReceive('raise')->andReturn(80_000_000);
    expect(app(BoostPrice::class)->now())->toBe(['share' => 80_000_000, 'least' => 25, 'percent' => 30]);
    $this->actingAs($this->mia)->get('/publish/cost')->assertInertia(fn ($page) => $page->where('boost.least', 25));
    $this->get('/publish/cost?for=rent')->assertInertia(fn ($page) => $page->where('boost', null));
    app(Settings::class)->set('boosts.by-snb', false, 'test');
    expect(app(BoostPrice::class)->now())->toBeNull();
});

it('puts the highest raise first, and all others from new to old', function (): void {
    $homes = collect(range(1, 6))->map(fn (int $one): Listing => ($this->home)([], 30 - $one));
    ($this->raise)($homes[0], 25, 500, 1);
    ($this->raise)($homes[1], 60, 500, 2);
    ($this->raise)($homes[2], 25, 500, 3);
    // The same raise: the newer home first. More than three may stand on top.
    ($this->raise)($homes[3], 40, 500, 4);
    expect(($this->ids)())->toBe([$homes[1]->id, $homes[3]->id, $homes[2]->id, $homes[0]->id, $homes[5]->id, $homes[4]->id]);
    // Raises of one home add up.
    ($this->raise)($homes[0], 40, 500, 5);
    expect(($this->ids)()[0])->toBe($homes[0]->id);
    // An order by price, and a search that it does not fit, stay as they are.
    $homes[5]->update(['price' => 900000]);
    app(Indexer::class)->refresh($homes[5]->id);
    expect(($this->ids)('&sort=high')[0])->toBe($homes[5]->id)->and(($this->ids)('&min=800000'))->toBe([$homes[5]->id]);
});

it('makes a home Featured above 30%, in every order, until it is sold', function (): void {
    [$small, $big, $none] = [($this->home)([], 9), ($this->home)([], 8), ($this->home)([], 7)];
    ($this->raise)($small, 150, 500, 1);
    ($this->raise)($big, 151, 500, 2);
    ($this->raise)($none, 400, null, 3);
    $marks = fn (string $more = ''): array => array_column($this->get("/search?market=buy&places=geelong-vic-3220{$more}")->viewData('page')['props']['homes'], 'mark', 'id');
    expect($marks())->toBe([$none->id => 'Boosted', $big->id => 'Featured', $small->id => 'Boosted'])->and($marks('&sort=low'))->toBe([$big->id => 'Featured']);
    // Two raises together pass the line.
    ($this->raise)($small, 25, 650, 4);
    expect($marks()[$small->id])->toBe('Featured');
    $this->travel(400)->days();
    expect(app(Shop::class)->tick())->toBe(0)->and($marks()[$big->id])->toBe('Featured');
    ($this->to)($big, Status::Sold);
    app(OnListingChanged::class)->handle(new RecordedEvent(['name' => 'listing.changed', 'payload' => ['listing_id' => $big->id, 'status' => 'sold', 'fields' => ['status']]]));
    expect(Boost::query()->where('listing_id', $big->id)->sole()->isLive())->toBeFalse();
    app(Settings::class)->set('boosts.featured-from', 90, 'test');
    expect($marks()[$small->id])->toBe('Boosted');
});

it('shows every home once, also with more raises than fit on a page', function (): void {
    $homes = collect(range(1, 50))->map(fn (int $one): Listing => ($this->home)([], 60 - $one));
    $homes->take(30)->each(fn (Listing $home, int $at) => ($this->raise)($home, 25 + $at, 500, 100 + $at));
    $all = [];

    for ($page = 1; ($ids = ($this->ids)("&page={$page}")) !== []; $page++) {
        $all = [...$all, ...$ids];
    }

    expect($all)->toHaveCount(50)->and(array_unique($all))->toHaveCount(50)->and(array_slice($all, 0, 30))->toBe($homes->take(30)->reverse()->pluck('id')->values()->all())->and($all[30])->toBe($homes[49]->id);
});

it('ends after the days that HQ set, and gives nothing again for free', function (): void {
    app(Settings::class)->set('boosts.days', 30, 'test');
    $home = ($this->home)();
    ($this->raise)($home, 25, 500, 1);
    $this->travel(31)->days();
    expect(app(Shop::class)->tick())->toBe(1)->and(Boost::query()->count())->toBe(1)->and(Boost::live()->count())->toBe(0);
});

it('takes an order for the sum that was typed, once, and refuses what is wrong', function (): void {
    $home = ($this->home)();
    $this->mock(BonusPlan::class, function ($plan): void {
        $plan->shouldReceive('raise')->andReturnUsing(fn (int $net, int $gross): int => intdiv($gross * 8, 10));
        $plan->shouldReceive('whole')->andReturn(50000);
    });
    $page = fn () => $this->actingAs($this->mia)->get("/boosts?home={$home->id}");
    $page()->assertInertia(fn ($page) => $page->where('raise.base', 500)->where('raise.share', 80_000_000)->where('raise.least', 25)->where('raise.percent', 30)->where('raise.featured', false));
    $till = $this->partialMock(Till::class);
    $till->shouldReceive('isOpen')->andReturn(true);
    $till->shouldReceive('raise')->once()->withArgs(fn (User $user, $role, int $id, string $words, int $cents, int $raise, ?int $base): bool => $id === $home->id && $cents === 20000 && $raise === 160 && $base === 500 && str_contains($words, 'SNB up by $160'))->andReturn('https://checkout.example.test/1');
    $this->from('/boosts')->post('/boosts', ['home' => $home->id, 'raise' => 24])->assertSessionHasErrors('raise');
    $this->post('/boosts', ['home' => $home->id, 'raise' => '25.5'])->assertSessionHasErrors('raise');
    $this->post('/boosts', ['home' => $home->id, 'raise' => 100001])->assertSessionHasErrors('raise');
    $this->actingAs($this->tom)->post('/boosts', ['home' => $home->id, 'raise' => 160])->assertNotFound();
    $this->actingAs($this->mia)->post('/boosts', ['home' => $home->id, 'raise' => 160], ['X-Inertia' => 'true'])->assertStatus(409);
    ($this->raise)($home, 160, 500, 6);
    ($this->raise)($home, 160, 500, 6);
    expect(Boost::query()->count())->toBe(1);
    $page()->assertInertia(fn ($page) => $page->where('raise.raised', 160)->where('raise.featured', true)->where('boosts.0.hasEnd', false));
});

it('keeps a home that was boosted by the day on top until its last day, below the raises', function (): void {
    [$day, $snb, $new] = [($this->home)([], 9), ($this->home)([], 8), ($this->home)([], 1)];
    ($this->paid)('boost', $day, $this->mia, 14, 22000, 1);
    ($this->raise)($snb, 25, 500, 2);
    expect(($this->ids)())->toBe([$snb->id, $day->id, $new->id]);
    $this->travel(15)->days();
    expect(($this->ids)())->toBe([$snb->id, $new->id, $day->id]);
});

it('goes on when the agent brings the home back within the days for a mistake, and not later', function (): void {
    [$home, $late] = [($this->home)(), ($this->home)()];
    ($this->raise)($home, 25, 500, 1);
    ($this->raise)($late, 25, 500, 2);
    ($this->to)($home, Status::Withdrawn);
    ($this->to)($late, Status::Withdrawn);
    expect(Boost::live()->count())->toBe(0);
    ($this->to)($home, Status::Draft);
    ($this->to)($home, Status::Active);
    expect(Boost::live()->pluck('listing_id')->all())->toBe([$home->id])->and(Boost::live()->sole()->hasEnd())->toBeFalse()->and(Boost::live()->sole()->ended_why)->toBeNull();
    $this->travel(2)->days();
    ($this->to)($late, Status::Active);
    expect(Boost::live()->count())->toBe(1);
    // Sold is the end.
    ($this->to)($home, Status::Sold);
    ($this->to)($home, Status::Active);
    expect(Boost::live()->count())->toBe(0);
});
