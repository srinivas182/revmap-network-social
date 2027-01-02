<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Tools\Contracts\BuyerTotals;
use App\Modules\Tools\HomeCheck;
use App\Modules\Tools\OnListingChanged;
use App\Modules\Tools\SeenHome;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    foreach (['module.tools', 'tools.checks', 'site.public', 'search.site', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $this->agent = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'North', 'owner_id' => $this->agent->id]);
    app(People::class)->add($this->agent, Role::Agent, $agency, 'active');
    $this->add = fn (string $number, array $with = []): Listing => app(Listings::class)->save(new Listing(['agency_id' => $agency->id, 'agent_id' => $this->agent->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => $number, 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 600000, 'beds' => 3, 'published_at' => now(), ...$with], null);
    $this->rate = fn (User $who, array $home, array $marks, array $with = []): HomeCheck => HomeCheck::query()->create(['user_id' => $who->id, ...$home, 'items' => array_map(fn (int $mark): array => ['mark' => $mark], $marks), 'version' => 1, ...$with]);
    $this->hear = fn (Listing $home, array $fields) => app(OnListingChanged::class)->handle(new RecordedEvent(['name' => 'listing.changed', 'payload' => ['listing_id' => $home->id, 'agency_id' => null, 'status' => $home->status->value, 'fields' => $fields]]));
    $this->alerts = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->orderBy('id')->pluck('title')->all();
});

it('shows the agent a total only from five buyers who said yes, and never who', function (): void {
    $home = ($this->add)('1');
    $people = User::factory()->count(6)->create();
    foreach ($people->take(4) as $one) {
        ($this->rate)($one, ['listing_id' => $home->id], ['kitchen' => 5, 'damp' => 1], ['counts' => true]);
    }
    ($this->rate)($people[4], ['listing_id' => $home->id], ['kitchen' => 1]);
    // Four, and one who did not say yes: nothing, not even how many.
    expect(app(BuyerTotals::class)->of($home->id))->toMatchArray(['isEnough' => false, 'people' => null, 'score' => null, 'worries' => []]);
    ($this->rate)($people[5], ['listing_id' => $home->id], ['kitchen' => 4, 'damp' => 2, 'roof' => 1], ['counts' => true]);
    $now = app(BuyerTotals::class)->of($home->id);
    expect($now)->toMatchArray(['isEnough' => true, 'people' => 5, 'liked' => ['Kitchen'], 'worries' => ['Water']])->and(json_encode($now))->not->toContain($people[5]->name);
    $this->actingAs($this->agent)->get("/listings/{$home->id}")->assertInertia(fn ($page) => $page->where('rated.people', 5)->where('rated.worries', ['Water']));
});

it('keeps the yes of the buyer, and it is off at first', function (): void {
    $home = ($this->add)('1');
    $ben = User::factory()->create();
    $save = fn (array $with = []) => $this->actingAs($ben)->putJson("/home-check/{$home->id}", ['version' => now()->getTimestampMs(), 'items' => ['light' => ['mark' => 5]], 'is_shown' => true, ...$with])->assertOk();
    $save();
    expect(HomeCheck::query()->sole()->counts)->toBeFalse();
    $this->travel(1)->minute();
    $save(['counts' => true]);
    expect(HomeCheck::query()->sole()->counts)->toBeTrue();
});

it('brings the marks along when a home comes onto SRE', function (): void {
    [$ben, $ana] = User::factory()->count(2)->create()->all();
    $this->actingAs($ben)->post('/my-homes', ['street_number' => '7', 'street' => 'Example St', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'name' => 'Weekend']);
    $seen = SeenHome::query()->sole();
    ($this->rate)($ben, ['seen_id' => $seen->id], ['light' => 5]);
    ($this->rate)($ana, ['seen_id' => $seen->id], ['light' => 2]);
    $home = ($this->add)('7');
    ($this->hear)($home, ['status']);
    expect($seen->refresh()->listing_id)->toBe($home->id)->and(HomeCheck::query()->where('listing_id', $home->id)->count())->toBe(2)->and(($this->alerts)($ben))->toBe(['A home you looked at is on SRE now'])
        ->and(DB::table('saved_homes')->where(['folder_id' => $seen->folder_id, 'listing_id' => $home->id])->exists())->toBeTrue();
    // Heard twice, told once.
    ($this->hear)($home, ['status']);
    expect(($this->alerts)($ben))->toHaveCount(1);
    $this->get('/my-homes')->assertInertia(fn ($page) => $page->has('homes', 1)->where('homes.0.isHere', true)->where('homes.0.score', 5));
});

it('tells who rated a home that it is sold or costs less, and nobody who said no', function (): void {
    [$ben, $ana] = User::factory()->count(2)->create()->all();
    $home = ($this->add)('1');
    ($this->rate)($ben, ['listing_id' => $home->id], ['light' => 5], ['verdict' => 'yes']);
    ($this->rate)($ana, ['listing_id' => $home->id], ['light' => 1], ['verdict' => 'no']);
    app(Listings::class)->save($home, ['price' => 560000], $this->agent);
    ($this->hear)($home->refresh(), ['price']);
    expect(($this->alerts)($ben))->toBe(['The price of a home you rated went down']);
    app(Listings::class)->save($home, ['price' => 590000], $this->agent);
    ($this->hear)($home->refresh(), ['headline']);
    app(Listings::class)->save($home, ['status' => 'sold'], $this->agent);
    ($this->hear)($home->refresh(), ['status']);
    expect(($this->alerts)($ben))->toHaveCount(2)->and(($this->alerts)($ben)[1])->toContain('is sold')->and(($this->alerts)($ana))->toBe([]);
});

it('gives HQ totals of a suburb from ten people on, without an address', function (): void {
    $home = ($this->add)('1');
    $people = User::factory()->count(10)->create();
    foreach ($people->take(9) as $at => $one) {
        ($this->rate)($one, ['listing_id' => $home->id], ['light' => 4]);
        $seen = SeenHome::query()->create(['user_id' => $one->id, 'address' => "{$at} Secret Street", 'plain' => "{$at} secret street", 'suburb' => 'Belmont', 'state' => 'VIC', 'postcode' => '3216']);
        ($this->rate)($one, ['seen_id' => $seen->id], ['light' => 2]);
    }
    $this->actingAs($people[0])->get('/admin/assessments')->assertNotFound();
    $see = fn () => $this->actingAs(staff())->get('/admin/assessments')->assertOk();
    $see()->assertInertia(fn ($page) => $page->has('suburbs', 0)->has('wanted', 0)->where('numbers.looks', 18));
    ($this->rate)($people[9], ['listing_id' => $home->id], ['light' => 4]);
    SeenHome::query()->create(['user_id' => $people[9]->id, 'address' => '99 Secret Street', 'plain' => '99 secret street', 'suburb' => 'Belmont', 'state' => 'VIC', 'postcode' => '3216']);
    $see()->assertInertia(fn ($page) => $page->has('suburbs', 1)->where('suburbs.0.place', 'Lara VIC')->where('suburbs.0.score', 4)->where('wanted.0.place', 'Belmont VIC')->where('wanted.0.homes', 10))->assertDontSee('Secret Street');
});

it('tells the agent how ready a buyer is only when the buyer says so', function (): void {
    $home = ($this->add)('1');
    $ben = User::factory()->create();
    ($this->rate)($ben, ['listing_id' => $home->id], ['light' => 5], ['verdict' => 'yes']);
    $this->actingAs($ben)->postJson("/home-check/{$home->id}/tell", ['agree' => true, 'when' => 'now', 'loan' => 'yes'])->assertOk();
    $said = implode(' ', DB::table('lead_events')->pluck('words')->all());
    expect($said)->toContain('Wants to buy: as soon as possible')->toContain('Loan: approved');
    $this->postJson("/home-check/{$home->id}/tell", ['agree' => true, 'when' => 'rich'])->assertUnprocessable();
});

it('goes from the score to the person who rates it too, with one press', function (): void {
    $home = ($this->add)('81');
    $buyer = User::factory()->create();
    $this->actingAs($buyer)->get("/home-check/{$home->id}")->assertInertia(fn ($page) => $page->where('mayInvite', true));
    $to = $this->post("/home-check/{$home->id}/invite")->assertRedirectContains('/saved/folders/')->headers->get('Location');
    expect($to)->toEndWith('?tab=people');
    $this->get((string) $to)->assertOk();
});
