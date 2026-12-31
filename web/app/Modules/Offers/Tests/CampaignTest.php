<?php

declare(strict_types=1);

namespace App\Modules\Offers\Tests;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Listing;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\Offers\Round;
use App\Modules\Offers\Rules;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Pulse\Contracts\HomeSteps;
use App\Modules\Sellers\Seller;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-19 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['module.offers', 'module.sellers', 'site.public', 'leads.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    app(Settings::class)->set('offers.advice', 'Sample Lawyers, 3 March 2027', 'test');
    DB::table('offer_states')->where('state', 'VIC')->update(['may_show_best' => true]);
    $make = function (string $name, Role $role, ?Agency $agency = null, bool $isStaff = false): User {
        $user = User::factory()->create(['name' => $name, 'is_staff' => $isStaff, 'phone' => '0400 000 000']);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $boss = User::factory()->create(['name' => 'Olive Owner']);
    $agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $boss->id]);
    $this->mia = $make('Mia Chen', Role::Agent, $agency);
    $this->tom = $make('Tom Other', Role::Agent);
    $this->ann = $make('Ann Archer', Role::Seller);
    $this->ben = $make('Ben Buyer', Role::Buyer);
    $this->cat = $make('Cat Cole', Role::Buyer);
    $this->staff = $make('Sue Staff', Role::Admin, null, true);
    $this->home = Listing::query()->create(['agent_id' => $this->mia->id, 'agency_id' => $agency->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()]);
    $this->set = ['home' => $this->home->id, 'day' => '2027-04-26', 'time' => '17:00', 'late' => true, 'early' => true, 'shows' => 'best', 'id' => false, 'deposit' => 10, 'days' => 60, 'conditions' => ['finance', 'building'], 'note' => null];
    $this->open = function (array $with = []): Round {
        $this->actingAs($this->mia)->post('/offers', [...$this->set, ...$with])->assertSessionHasNoErrors();

        return Round::query()->latest('id')->firstOrFail();
    };
    $this->bid = fn (User $who, Round $round, int $price, array $with = []) => $this->actingAs($who)->post("/offers/{$round->id}/offer", ['price' => $price, 'deposit' => 10, 'days' => 60, 'conditions' => [], 'words' => null, 'agree' => true, 'agreement' => Rules::agreement(app(OpenTimes::class)->home($this->home->id)->host), ...$with]);
    $this->full = fn (User $who, Round $round, int $price, array $more = []) => ($this->bid)($who, $round, $price, ['more' => ['buyers' => [['for' => 'me', 'first' => Str::before($who->name, ' '), 'last' => Str::after($who->name, ' '), 'email' => $who->email, 'phone' => '0412 345 678']], 'loan' => ['needs' => false], ...$more]]);
    $this->sells = fn () => Seller::query()->create(['listing_id' => $this->home->id, 'user_id' => $this->ann->id, 'email' => $this->ann->email, 'status' => 'active']);
    $this->alerts = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->orderBy('id')->pluck('title')->all();
});

it('shows only the office as helpers, and the agents of the home by themselves', function (): void {
    $agency = Agency::query()->where('name', 'Bay Realty')->sole();
    [$zoe, $leo] = [User::factory()->create(['name' => 'Zoe Agent']), User::factory()->create(['name' => 'Leo Office'])];
    app(People::class)->add($zoe, Role::Agent, $agency, 'active');
    app(People::class)->add($leo, Role::Staff, $agency, 'active');
    $this->home->update(['with_agents' => [$zoe->id]]);
    $this->actingAs($this->mia)->get("/offers/setup/{$this->home->id}")->assertInertia(fn ($page) => $page->where('team', [$leo->id => 'Leo Office'])->where('agents', ['Mia Chen', 'Zoe Agent']));
});

it('lets buyers register, tells them the news, and starts the countdown after enough of them', function (): void {
    $round = ($this->open)(['day' => null, 'options' => ['buyers' => ['count', 'clock'], 'public' => ['count'], 'take' => false, 'starts' => ['offers' => 2, 'days' => 3, 'at' => '17:00', 'who' => 'buyers']]]);
    ($this->full)($this->ben, $round, 600000)->assertSessionHasErrors('offer');
    $this->post("/offers/{$round->id}/register")->assertSessionHasNoErrors();
    $this->post("/offers/{$round->id}/register")->assertSessionHasNoErrors();
    expect($round->refresh()->waits())->toBeTrue()->and(app(HomeOffers::class)->of($this->home->id, $this->ben->id))->toMatchArray(['count' => 1, 'registered' => true, 'takes' => false, 'watchOnly' => true]);
    $this->actingAs($this->cat)->post("/offers/{$round->id}/register")->assertSessionHasNoErrors();
    expect($round->refresh()->waits())->toBeFalse()->and($round->ends_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'))->toBe('2027-04-22 17:00')->and(($this->alerts)($this->ben))->toContain('The countdown has started');
    // The agent is no buyer.
    $this->actingAs($this->mia)->post("/offers/{$round->id}/register");
    expect($round->buyers())->toBe(2);
});

it('counts a duration from the start of the campaign, and takes offers after the end when the agent wants that', function (): void {
    $round = ($this->open)(['day' => null, 'options' => ['buyers' => ['count'], 'public' => [], 'run' => 7, 'after' => true]]);
    expect($round->ends_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'))->toBe('2027-04-26 17:00');
    $this->travel(8)->days();
    ($this->full)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    expect($round->refresh()->ends_at->isPast())->toBeTrue();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/choose/{$round->offers()->sole()->id}", ['agrees' => true])->assertSessionHasNoErrors();
    ($this->full)($this->cat, $round, 700000)->assertSessionHasErrors('offer');
});

it('goes on without a countdown until the agent ends it', function (): void {
    $this->actingAs($this->mia)->post('/offers', [...$this->set, 'day' => null])->assertSessionHasErrors('day');
    $round = ($this->open)(['day' => null, 'options' => ['buyers' => ['count'], 'public' => [], 'endless' => true]]);
    expect(implode(' ', Rules::of($round, 'Australia/Melbourne')))->toContain('There is no countdown')->not->toContain('close on')->and($round->may_end_early)->toBeTrue();
    $this->travel(70)->days();
    $this->artisan('offers:clock')->assertSuccessful();
    expect($round->refresh()->takesOffers())->toBeTrue()->and($round->ends_at->gt(now()->addDays(80)))->toBeTrue();
});

it('lets the agent select the winner with one yes, also with a doubtful offer', function (): void {
    ($this->sells)();
    $round = ($this->open)();
    ($this->full)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    $offer = $round->offers()->sole();
    $offer->update(['flag' => 'The buyer used the same browser as the agent.']);
    $this->actingAs($this->mia)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('asksCode', false)->where('agentDecides', true)->where('offers.0.held', false)->where('offers.0.member', $this->ben->share_code)->has('setup.options'));
    $this->post("/offers/{$round->id}/choose/{$offer->id}")->assertSessionHasErrors('agrees');
    $this->post("/offers/{$round->id}/choose/{$offer->id}", ['agrees' => true])->assertSessionHasNoErrors();

    // The winner is filled in when the home is marked as sold, and the offer counts in what the home brought.
    $this->get("/listings/{$round->listing_id}")->assertInertia(fn ($page) => $page->where('winner.lead', $offer->fresh()->lead_id)->where('winner.price', $offer->now()->price));
    expect(app(HomeSteps::class)->between($round->listing_id, CarbonImmutable::now()->subDay(), CarbonImmutable::now()->addHours(2), 'Australia/Melbourne')['offers'])->toBe(1);
    expect($round->refresh()->status)->toBe('agreed')->and($this->home->refresh()->status->value)->toBe('under_offer')->and(($this->alerts)($this->ben))->toContain('The seller says yes to your offer');
});

it('shows live steps with codes, and amounts only where the agent shows them', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count', 'rank', 'best'], 'public' => ['best']]]);
    ($this->full)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    ($this->full)($this->cat, $round, 650000)->assertSessionHasNoErrors();
    $seen = app(HomeOffers::class)->of($this->home->id, $this->ben->id)['activity'];
    expect($seen)->toHaveCount(2)->and(collect($seen)->firstWhere('isMine', true)['price'])->toBe(60000000)->and(collect($seen)->firstWhere('isBest', true)['price'])->toBe(65000000);
    $public = app(HomeOffers::class)->of($this->home->id, null)['activity'];
    expect(collect($public)->where('isBest', false)->pluck('price')->all())->toBe([null])->and(json_encode($public))->not->toContain('Ben')->and($public[0]['code'])->toHaveLength(4);
});

it('lets the agent show prices with an expression of interest, never with a tender, and takes every condition', function (): void {
    $all = ['count', 'rank', 'best', 'values', 'firm', 'clock'];
    $round = ($this->open)(['method' => 'interest', 'conditions' => [], 'options' => ['buyers' => $all, 'public' => $all]]);
    expect($round->options['buyers'])->toBe($all)->and($round->options['public'])->toBe($all)->and($round->terms['conditions'])->toBe(array_keys(Round::CONDITIONS));
    $round->update(['status' => 'ended']);
    expect(($this->open)(['method' => 'tender', 'options' => ['buyers' => $all, 'public' => $all]])->options['buyers'])->toBe(['clock']);
});

it('changes who helps, the legal contacts and the messages after the launch, and never the rules', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count'], 'public' => []]]);
    $leo = User::factory()->create(['name' => 'Leo Office']);
    app(People::class)->add($leo, Role::Staff, Agency::query()->where('name', 'Bay Realty')->sole(), 'active');
    $this->put("/offers/{$round->id}/settings", ['helpers' => [$leo->id], 'legal' => ['firm' => 'Bay Law', 'name' => 'Lee', 'email' => 'lee@example.test', 'phone' => '0412 345 678'], 'tells' => false, 'options' => ['near' => false, 'hour' => true], 'deposit' => 15])->assertSessionHasNoErrors();
    expect($round->refresh())->helpers->toBe([$leo->id])->tells->toBeFalse()->and($round->legal['firm'])->toBe('Bay Law')->and($round->options['near'])->toBeFalse()->and($round->terms['deposit'])->toBe(10)->and(($this->alerts)($leo))->toBe(['You look after the offers of a home']);
    $this->put("/offers/{$round->id}/settings", ['helpers' => [$this->tom->id]])->assertSessionHasErrors('helpers.0');
    $this->actingAs($this->ben)->put("/offers/{$round->id}/settings", ['tells' => true])->assertNotFound();
});

it('keeps the whole form of the old site: middle name, address, document, a bank date and the address of the conveyancer', function (): void {
    $round = ($this->open)(['type' => 'serious', 'options' => ['buyers' => ['count'], 'public' => []]]);
    $buyer = ['for' => 'me', 'first' => 'Ben', 'middle' => 'J', 'last' => 'Buyer', 'email' => 'ben@example.test', 'phone' => '0412 345 678', 'address' => '5 Bay Road', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'docType' => 'licence', 'docNumber' => 'X1'];
    $send = fn (array $legal, array $loan) => ($this->bid)($this->ben, $round, 600000, ['papers' => [UploadedFile::fake()->image('id.jpg')], 'legal' => $legal, 'more' => ['buyers' => [$buyer], 'loan' => ['needs' => true, 'spoke' => true, 'sum' => 400000, 'lender' => 'Bay Bank', ...$loan]]]);
    $send(['name' => 'Kim', 'firm' => 'Kim Law', 'email' => 'kim@example.test', 'phone' => '0412 345 678', 'state' => 'XX'], ['days' => 14])->assertSessionHasErrors('legal.state');
    $send(['firm' => 'Kim Law', 'email' => 'kim@example.test', 'phone' => '0412 345 678', 'street' => '1 Law Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'reference' => 'K-1'], [])->assertSessionHasErrors('more.loan.days');
    $send(['firm' => 'Kim Law', 'email' => 'kim@example.test', 'phone' => '0412 345 678', 'street' => '1 Law Street', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'reference' => 'K-1'], ['date' => '2027-05-20'])->assertSessionHasNoErrors();
    $offer = $round->offers()->sole();
    expect($offer->details['buyers'][0]['suburb'])->toBe('Lara')->and($offer->legal['street'])->toBe('1 Law Street')->and(DB::table('offers')->value('details'))->not->toContain('X1');
});

it('changes the rules until the first buyer registers, and never after that', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count', 'clock'], 'public' => []]]);
    $ends = $round->ends_at;
    $rules = ['method' => 'treaty', 'type' => 'serious', 'id' => false, 'deposit' => 5, 'days' => 45, 'note' => 'The shed goes', 'options' => ['buyers' => ['count', 'firm'], 'public' => ['count', 'clock'], 'firm' => true, 'deposit' => 20000]];
    $this->actingAs($this->ben)->put("/offers/{$round->id}/settings", $rules)->assertNotFound();
    $this->actingAs($this->mia)->put("/offers/{$round->id}/settings", [...$rules, 'deposit' => 50])->assertSessionHasErrors('deposit');
    $this->put("/offers/{$round->id}/settings", $rules)->assertSessionHasNoErrors();
    $round->refresh();
    // Serious buyers always show who they are. The countdown is not touched.
    expect($round->type)->toBe('serious')->and($round->needs_id)->toBeTrue()->and($round->has_clock)->toBeFalse()->and($round->ends_at->equalTo($ends))->toBeTrue()
        ->and($round->terms)->toMatchArray(['deposit' => 5, 'days' => 45, 'conditions' => [], 'note' => 'The shed goes'])->and($round->options)->toMatchArray(['buyers' => ['count', 'firm'], 'public' => ['count', 'clock'], 'firm' => true, 'deposit' => 20000, 'near' => true])
        ->and((string) $round->steps()->latest('id')->reorder('id', 'desc')->first()?->words)->toContain('The rules changed before the first buyer')->toContain('no conditions');
    // A tender is sealed, whatever was ticked.
    $this->put("/offers/{$round->id}/settings", [...$rules, 'method' => 'tender', 'options' => ['buyers' => ['count', 'best'], 'public' => ['best'], 'firm' => false]])->assertSessionHasNoErrors();
    expect($round->refresh()->options)->toMatchArray(['buyers' => [], 'public' => []])->and($round->shows)->toBe('none')->and($round->may_end_early)->toBeFalse()->and($round->late_minutes)->toBe(0);

    $this->actingAs($this->ben)->post("/offers/{$round->id}/register")->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->put("/offers/{$round->id}/settings", $rules)->assertSessionHasErrors('method');
    expect($round->refresh()->method)->toBe('tender');
    // The team and the messages still change.
    $this->put("/offers/{$round->id}/settings", ['tells' => false])->assertSessionHasNoErrors();
    expect($round->refresh()->tells)->toBeFalse();
});

it('keeps a paused countdown paused when the rules change', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count', 'clock'], 'public' => []]]);
    $round->update(['options' => [...$round->options, 'paused' => 3600]]);
    $this->put("/offers/{$round->id}/settings", ['method' => 'treaty', 'type' => 'intent', 'id' => false, 'deposit' => 10, 'days' => 60, 'options' => ['buyers' => ['count'], 'public' => [], 'firm' => false]])->assertSessionHasNoErrors();
    expect($round->refresh()->pausedFor())->toBe(3600);
});
