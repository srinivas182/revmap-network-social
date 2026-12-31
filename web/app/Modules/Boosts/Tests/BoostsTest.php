<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Tests;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Product;
use App\Modules\Billing\Rule;
use App\Modules\Boosts\Boost;
use App\Modules\Boosts\BoostsWork;
use App\Modules\Boosts\Early;
use App\Modules\Boosts\Effect;
use App\Modules\Boosts\Guest;
use App\Modules\Boosts\OnListingChanged;
use App\Modules\Boosts\OnPaid;
use App\Modules\Boosts\Pass;
use App\Modules\Boosts\Phase;
use App\Modules\Boosts\Shop;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Modules\Rewards\RewardRule;
use App\Modules\Search\Contracts\SearchEngine;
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
    // The way by the day, which HQ can still choose. RaisesTest has the way of Wes.
    app(Settings::class)->set('boosts.by-snb', false, 'test');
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
});

it('keeps a home in Early Access out of everything public', function (): void {
    $home = ($this->home)();
    expect(($this->ids)())->toBe([$home->id]);
    ($this->to)($home, Status::Draft);
    ($this->to)($home, Status::EarlyAccess);
    // Also when the change comes from someone who may see it.
    $this->actingAs($this->mia);
    app(Indexer::class)->refresh($home->id);
    expect(DB::table('search_homes')->where('listing_id', $home->id)->exists())->toBeFalse();
    auth()->logout();
    app(Early::class)->follow($home->id, 'early_access');

    foreach (['/search?market=buy', '/suburb/geelong-vic-3220', "/property/{$home->id}", "/property/{$home->refresh()->street_number}-secret-road-geelong-vic-3220-{$home->id}", '/early'] as $page) {
        $this->get($page)->assertDontSee('Secret Road');
    }

    $this->get("/property/{$home->id}")->assertInertia(fn ($page) => $page->component('site/early')->where('home.suburb', 'Geelong'))->assertSee('noindex', false);
    $this->getJson("/book/{$home->id}")->assertNotFound();
    $this->actingAs($this->ben)->get("/property/{$home->id}")->assertInertia(fn ($page) => $page->component('site/early'));
});

it('shows the homes of Early Access in the search, only to a person who may open them', function (): void {
    $home = ($this->home)(['status' => 'draft']);
    $open = ($this->home)();
    ($this->to)($home, Status::EarlyAccess);
    app(Early::class)->follow($home->id, 'early_access');
    app(Indexer::class)->refresh($home->id);
    $ids = fn (string $more = ''): array => array_column($this->get("/search?early=1{$more}")->assertOk()->viewData('page')['props']['homes'], 'id');
    $near = "/search/near?id={$home->id}&box=0,0,1,1&early=1";

    // Nobody without a key, on the page, the map or behind a pin.
    $this->get('/search?early=1')->assertRedirect('/early');
    $this->getJson($near)->assertOk()->assertExactJson([]);
    $this->getJson("/search/features/{$home->id}?early=1")->assertNotFound();
    $this->getJson('/search/pins?early=1&box=140,-40,150,-30')->assertOk()->assertExactJson([]);
    expect(($this->ids)())->toBe([$open->id]);

    // Step 1 is for agents. A member waits, and reads when it opens.
    ($this->paid)('early', null, $this->ben, 30);
    $this->actingAs($this->ben)->get('/search?early=1')->assertRedirect('/early');
    $this->get('/early/homes')->assertRedirect('/early');
    Phase::query()->update(['agents_until' => now()->subMinute()]);
    expect($ids())->toBe([$home->id])->and($ids('&beds=3&max=700000&sort=low'))->toBe([$home->id])->and($ids('&beds=4'))->toBe([])->and(($this->ids)())->toBe([$open->id]);
    $this->get('/early/homes')->assertRedirect('/search?early=1');
    $this->getJson($near)->assertOk()->assertJsonCount(1);
    $this->get('/search')->assertInertia(fn ($page) => $page->where('keys', 1)->where('early', 1));
    // Another buyer still sees nothing, and a saved search never keeps it.
    $this->actingAs($this->cat)->get('/search?early=1')->assertRedirect('/early');
    // On the market it stands with the others, and not here.
    ($this->to)($home, Status::Active);
    app(Indexer::class)->refresh($home->id);
    expect(DB::table('search_early')->count())->toBe(0)->and(DB::table('search_homes')->count())->toBe(2);
});

it('opens it for a member and for a guest, who can ask, book and look', function (): void {
    $home = ($this->home)(['status' => 'draft']);
    ($this->to)($home, Status::EarlyAccess);
    app(Early::class)->follow($home->id, 'early_access');
    ($this->paid)('early', null, $this->ben, 30);
    // Step 1 is over.
    Phase::query()->update(['agents_until' => now()->subMinute()]);
    expect(Pass::query()->sole()->ends_at->toDateString())->toBe('2027-05-26');
    $slug = '1-secret-road-geelong-vic-3220-'.$home->id;
    $this->actingAs($this->ben)->get("/property/{$slug}")->assertInertia(fn ($page) => $page->component('site/property')->where('early', fn (string $opens): bool => str_starts_with($opens, '2027-05-08')))->assertSee('noindex', false);
    $this->get('/early')->assertInertia(fn ($page) => $page->where('isMember', true)->has('homes', 1)->where('homes.0.id', $home->id));
    $this->getJson("/book/{$home->id}")->assertOk();

    // A guest sees one home, with the email that was invited.
    $this->actingAs($this->tom)->postJson("/early/home/{$home->id}/guests", ['email' => $this->cat->email])->assertNotFound();
    $this->actingAs($this->mia)->postJson("/early/home/{$home->id}/guests", ['email' => $this->cat->email])->assertOk()->assertJsonPath('guests.0.opened', false);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->cat->email));
    $token = Guest::query()->sole()->token;
    $this->actingAs($this->staff)->get("/early/in/{$token}")->assertInertia(fn ($page) => $page->component('boosts/not-yours'));
    $this->actingAs($this->cat)->get("/early/in/{$token}")->assertRedirect("/property/{$home->id}");
    $this->get("/property/{$slug}")->assertInertia(fn ($page) => $page->component('site/property'));
    $second = ($this->home)(['status' => 'early_access']);
    app(Early::class)->follow($second->id, 'early_access');
    Phase::query()->update(['agents_until' => now()->subMinute()]);
    $this->get("/property/{$second->id}")->assertInertia(fn ($page) => $page->component('site/early'));

    // The key ends with the pass.
    $this->travel(31)->days();
    $home->update(['status' => 'early_access']);
    $this->actingAs($this->ben)->get("/property/{$slug}")->assertInertia(fn ($page) => $page->component('site/early'));
});

it('opens each home on time, first as Coming soon and then for everyone', function (): void {
    $home = ($this->home)(['status' => 'draft']);
    ($this->to)($home, Status::EarlyAccess);
    app(Early::class)->follow($home->id, 'early_access');
    $this->actingAs($this->mia)->putJson("/early/home/{$home->id}", ['agents' => 2, 'days' => 3, 'soon' => 2])->assertOk();
    $this->actingAs($this->tom)->putJson("/early/home/{$home->id}", ['agents' => 1, 'days' => 1, 'soon' => 0])->assertNotFound();
    expect(app(Early::class)->tick())->toBe(0);
    $this->travel(5)->days();
    expect(app(Early::class)->tick())->toBe(1)->and($home->refresh()->status)->toBe(Status::ComingSoon);
    $this->travel(2)->days();
    expect(app(Early::class)->tick())->toBe(1)->and($home->refresh()->status)->toBe(Status::Active)->and($home->published_at->isToday())->toBeTrue();
    app(Early::class)->tick();
    expect(Phase::query()->count())->toBe(0);
});

it('tells a member once about a home that fits, and nobody else', function (): void {
    ($this->paid)('early', null, $this->ben, 30);
    ($this->paid)('early', null, $this->cat, 30, bill: 2);
    $this->actingAs($this->ben)->put('/early/wants', ['places' => [], 'most' => 700000, 'beds' => 3])->assertSessionHasNoErrors();
    $this->actingAs($this->cat)->put('/early/wants', ['places' => [], 'most' => 500000, 'beds' => null])->assertSessionHasNoErrors();
    $home = ($this->home)(['status' => 'early_access']);
    app(Early::class)->follow($home->id, 'early_access');
    // In step 1 only agents see it, so members hear nothing yet.
    app(Early::class)->tick();
    expect(($this->alerts)($this->ben))->toBe([]);
    $this->travel(5)->days();
    app(Early::class)->tick();
    app(Early::class)->tick();
    expect(($this->alerts)($this->ben))->toBe(['New in Geelong, before everyone else'])->and(($this->alerts)($this->cat))->toBe([]);
    // More time comes on top, and the end is told once.
    ($this->paid)('early', null, $this->ben, 30, bill: 3);
    expect(Pass::query()->where('user_id', $this->ben->id)->sole()->ends_at->toDateString())->toBe('2027-06-25');
});

it('puts a boosted home on top, marked, only where it fits, and counts each home once', function (): void {
    $homes = collect(range(1, 6))->map(fn (int $one): Listing => ($this->home)(['price' => 100000 * $one + 300000], 30 - $one));
    $old = $homes[0];
    expect(($this->ids)()[5])->toBe($old->id);
    ($this->paid)('boost', $old, $this->mia);
    $page = $this->get('/search?market=buy&places=geelong-vic-3220')->viewData('page')['props'];
    expect($page['homes'][0]['id'])->toBe($old->id)->and($page['homes'][0]['mark'])->toBe('Boosted')->and(array_count_values(array_column($page['homes'], 'id'))[$old->id])->toBe(1)->and($page['homes'])->toHaveCount(6)->and($page['homes'][1])->not->toHaveKey('mark');
    // It never shows to someone it does not fit, and never changes an order by price.
    expect(($this->ids)('&min=500000'))->not->toContain($old->id)->and(($this->ids)('&sort=high')[5])->toBe($old->id);
    expect(Boost::query()->sole()->before['place'])->toBe(6)->and((int) DB::table('home_ranks')->value('place'))->toBe(1);
    // At most three stand on top. Who paid more stands first.
    foreach ([1, 2, 3] as $at) {
        ($this->paid)('boost', $homes[$at], $this->mia, amount: 25000 + $at * 1000, bill: 10 + $at);
    }
    expect(array_slice(($this->ids)(), 0, 4))->toBe([$homes[3]->id, $homes[2]->id, $homes[1]->id, $homes[5]->id]);
    app(Features::class)->change('boosts.on', Audience::Off, 'test');
    expect(($this->ids)()[0])->toBe($homes[5]->id);
});

it('shows every page of a long list once, also with boosted homes on top', function (): void {
    $homes = collect(range(1, 50))->map(fn (int $one): Listing => ($this->home)([], 60 - $one));
    ($this->paid)('boost', $homes[0], $this->mia);
    ($this->paid)('boost', $homes[48], $this->mia, bill: 2);
    $all = [];

    for ($page = 1; ($ids = ($this->ids)("&page={$page}")) !== []; $page++) {
        $all = [...$all, ...$ids];
    }

    expect($all)->toHaveCount(50)->and(array_unique($all))->toHaveCount(50);
});

it('gives every featured home the same share', function (): void {
    $homes = collect(range(1, 3))->map(fn (): Listing => ($this->home)());
    $homes->each(fn (Listing $home, int $at) => ($this->paid)('featured', $home, $this->mia, 7, 9000, 20 + $at));
    $seen = [];

    foreach (range(1, 30) as $ignored) {
        $one = $this->get('/search?market=buy&places=geelong-vic-3220')->viewData('page')['props']['featured'];
        expect($one['mark'])->toBe('Featured');
        $seen[$one['id']] = ($seen[$one['id']] ?? 0) + 1;
    }

    expect(array_values($seen))->toBe([10, 10, 10]);
    // A robot does not use up a share.
    $this->get('/search?market=buy', ['User-Agent' => 'Googlebot/2.1']);
    expect((int) DB::table('boost_shows')->sum('shown'))->toBe(30);
});

it('says the price, the bonus and the share before anyone pays, and charges once', function (): void {
    $home = ($this->home)();
    $boost = ($this->sell)(Kind::Boost, 14, 22000);
    ($this->sell)(Kind::Featured, 7, 9900);
    $this->mock(BonusPlan::class)->shouldReceive('raise')->with(20000, 22000, 'VIC 3220', true, \Mockery::type('int'))->andReturn(16000);
    ($this->paid)('featured', ($this->home)(), $this->tom, 7, 9900, 5);
    $this->actingAs($this->mia)->get("/boosts?home={$home->id}")->assertInertia(fn ($page) => $page->component('boosts/index')->where('shelf.boosts.0.raise', 16000)->where('shelf.boosts.0.price', 22000)->where('shelf.featured.0.share', 50));
    $till = $this->partialMock(Till::class);
    $till->shouldReceive('shelf')->andReturnUsing(fn (string $kind): array => $kind === 'boost' ? [['id' => $boost->id, 'name' => 'Boost', 'rule' => ['days' => 14]]] : []);
    $till->shouldReceive('price')->andReturn(22000);
    $till->shouldReceive('isOpen')->andReturn(true);
    $till->shouldReceive('buy')->once()->andReturn('https://checkout.example.test/1');
    $this->actingAs($this->tom)->post('/boosts', ['home' => $home->id, 'product' => $boost->id])->assertNotFound();
    $this->actingAs($this->mia)->post('/boosts', ['home' => $home->id, 'product' => $boost->id], ['X-Inertia' => 'true'])->assertStatus(409);
    ($this->paid)('boost', $home, $this->mia, bill: 6);
    ($this->paid)('boost', $home, $this->mia, bill: 6);
    expect(Boost::query()->where('kind', 'boost')->count())->toBe(1);
    $this->post('/boosts', ['home' => $home->id, 'product' => $boost->id])->assertSessionHasErrors('order');
});

it('shows before and after, and tells the truth when it did not help', function (): void {
    $home = ($this->home)();
    foreach (range(1, 14) as $ago) {
        ($this->look)($home, 10, $ago);
    }
    ($this->paid)('boost', $home, $this->mia, 7);
    $boost = Boost::query()->sole();
    expect($boost->before)->toMatchArray(['people' => 10.0, 'days' => 14]);
    expect(app(Effect::class)->of($boost)['verdict'])->toBe('wait');
    $this->travel(4)->days();
    foreach ([1, 2, 3] as $ago) {
        ($this->look)($home, 16, $ago);
    }
    expect(app(Effect::class)->of($boost))->toMatchArray(['people' => 16.0, 'verdict' => 'more'])->and(app(Effect::class)->of($boost)['words'])->toContain('60% more');
    $this->actingAs($this->mia)->get("/boosts/{$boost->id}")->assertInertia(fn ($page) => $page->component('boosts/show')->where('days', fn ($days): bool => count($days) === 19));
    $this->actingAs($this->tom)->get("/boosts/{$boost->id}")->assertNotFound();
});

it('does not call a small rise help', function (): void {
    $home = ($this->home)();
    foreach (range(1, 14) as $ago) {
        ($this->look)($home, 100, $ago);
    }
    ($this->paid)('boost', $home, $this->mia, 7);
    $this->travel(3)->days();
    foreach ([1, 2] as $ago) {
        ($this->look)($home, 104, $ago);
    }
    $boost = Boost::query()->sole();
    expect(app(Effect::class)->of($boost)['verdict'])->toBe('less')->and(app(Effect::class)->of($boost)['words'])->toContain('about the same');
    app(Settings::class)->set('boosts.helped', 3, 'test');
    expect(app(Effect::class)->of($boost)['verdict'])->toBe('more');
});

it('gives the same days again once when it brought no more people', function (bool $isOn): void {
    app(Settings::class)->set('boosts.again', $isOn, 'test');
    $home = ($this->home)();
    foreach (range(1, 14) as $ago) {
        ($this->look)($home, 10, $ago);
    }
    ($this->paid)('boost', $home, $this->mia, 7);
    $this->travel(8)->days();
    expect(app(Shop::class)->tick())->toBe(1)->and(app(Shop::class)->tick())->toBe(0);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->mia->email) && str_contains(implode(' ', $mail->letter->lines), 'did not bring more people'));
    expect(Boost::query()->whereNotNull('again_of')->count())->toBe($isOn ? 1 : 0);
    $this->travel(8)->days();
    app(Shop::class)->tick();
    expect(Boost::query()->count())->toBe($isOn ? 2 : 1);
})->with([true, false]);

it('stops when the home is sold', function (): void {
    $home = ($this->home)();
    ($this->paid)('boost', $home, $this->mia);
    ($this->to)($home, Status::Sold);
    app(OnListingChanged::class)->handle(new RecordedEvent(['name' => 'listing.changed', 'payload' => ['listing_id' => $home->id, 'status' => 'sold', 'fields' => ['status']]]));
    expect(Boost::query()->sole()->isLive())->toBeFalse()->and(Boost::query()->sole()->ended_why)->toContain('new owner');
});

it('never loses the money of someone who paid for a home that had gone', function (): void {
    $home = ($this->home)();
    ($this->to)($home, Status::Withdrawn);
    ($this->paid)('boost', $home, $this->mia, bill: 40);
    expect(Boost::query()->sole())->is_owed->toBeTrue()->isLive()->toBeFalse()->and(app(BoostsWork::class)->waiting()[0]->kind)->toBe('Money to give back');
});

it('counts one bill once, and takes only its own days back', function (): void {
    ($this->paid)('early', null, $this->ben, 30, bill: 50);
    ($this->paid)('early', null, $this->ben, 30, bill: 50);
    ($this->paid)('early', null, $this->ben, 90, bill: 51);
    expect(Pass::query()->sole()->ends_at->toDateString())->toBe('2027-08-24');
    app(Early::class)->unpaid($this->ben->id, 50);
    app(Early::class)->unpaid($this->ben->id, 50);
    expect(Pass::query()->sole()->ends_at->toDateString())->toBe('2027-07-25');
});

it('raises the bonus of the home through the rule for sharers', function (): void {
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    expect(app(BonusPlan::class)->raise(20000, 22000, 'VIC 3220'))->toBeNull();
    RewardRule::query()->create(['name' => 'Social', 'kind' => 'listing', 'part' => 'social', 'status' => 'live', 'terms' => ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 14]]);
    expect(app(BonusPlan::class)->raise(20000, 22000, 'VIC 3220'))->toBe(17600);
    // An agent who pays extra: half for people who share, half for SRE.
    RewardRule::query()->sole()->update(['terms' => ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'sold', 'days' => 14, 'raise' => 5000]]);
    expect(app(BonusPlan::class)->raise(20000, 22000, 'VIC 3220', true))->toBe(11000)->and(app(BonusPlan::class)->raise(20000, 22000, 'VIC 3220'))->toBe(17600);
});

it('counts where a home stands in its own suburb', function (): void {
    [$old, $new] = [($this->home)([], 20), ($this->home)([], 2)];
    ($this->home)(['suburb' => 'Lara', 'postcode' => '3212'], 1);
    expect(app(SearchEngine::class)->place($old->id, [], 3))->toBe(['place' => 2, 'of' => 2])->and(app(SearchEngine::class)->place($old->id, [$old->id], 3)['place'])->toBe(1)->and(app(SearchEngine::class)->place($new->id, [$old->id], 3)['place'])->toBe(2);
    expect(Lead::query()->count())->toBe(0);
    $this->actingAs($this->staff)->get('/admin/boosts')->assertOk();
});
