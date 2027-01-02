<?php

declare(strict_types=1);

namespace App\Modules\Offers\Tests;

use App\Models\User;
use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Product;
use App\Modules\Billing\Rule as PackageRule;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\Offers\Deal;
use App\Modules\Offers\Offer;
use App\Modules\Offers\OffersWork;
use App\Modules\Offers\OnListingChanged;
use App\Modules\Offers\OnPaid;
use App\Modules\Offers\Round;
use App\Modules\Offers\Rules;
use App\Modules\Offers\Step;
use App\Modules\Offers\Version;
use App\Modules\People\Agency;
use App\Modules\People\AgentProfile;
use App\Modules\People\Contracts\Signatures;
use App\Modules\People\People;
use App\Modules\Sellers\Seller;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Events\RecordedEvent;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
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

it('opens offers for a home in one step, and only for who sells it', function (): void {
    $this->actingAs($this->tom)->post('/offers', $this->set)->assertNotFound();
    $this->actingAs($this->ben)->post('/offers', $this->set)->assertNotFound();
    $round = ($this->open)();
    expect($round->ends_at->toIso8601String())->toBe('2027-04-26T07:00:00+00:00')->and($round->stage())->toBe('takes');
    // One at a time.
    $this->post('/offers', $this->set)->assertSessionHasErrors('home');
    expect(fn () => DB::transaction(fn () => Round::query()->create([...$round->only(['listing_id', 'ends_at', 'first_end', 'terms'])])))->toThrow(QueryException::class);
    $this->get('/offers')->assertInertia(fn ($page) => $page->component('offers/index')->has('rounds', 1)->has('homes', 0));
});

it('takes an offer, a better one and never a lower price', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000, ['agree' => false])->assertSessionHasErrors('agree');
    ($this->bid)($this->ben, $round, 600000, ['conditions' => ['sale']])->assertSessionHasErrors('conditions');
    ($this->bid)($this->ben, $round, 600000, ['conditions' => ['finance']])->assertSessionHasNoErrors();
    ($this->bid)($this->ben, $round, 590000)->assertSessionHasErrors('price');
    ($this->bid)($this->ben, $round, 610000)->assertSessionHasNoErrors();
    ($this->bid)($this->ben, $round, 610000)->assertSessionHasErrors('price');
    $offer = Offer::query()->sole();
    expect($offer->versions()->count())->toBe(2)->and($offer->lead_id)->not->toBeNull();
    $this->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->component('offers/make')->where('mine.versions.0.price', 61000000)->where('mine.isBest', true)->where('others.count', 1)->missing('offers')->missing('steps'));
    // The people who sell it cannot offer.
    ($this->bid)($this->mia, $round, 900000)->assertSessionHasErrors('offer');
    $this->actingAs($this->mia)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->component('offers/board')->where('offers.0.name', 'Ben Buyer')->has('steps', 3));
    $this->actingAs($this->tom)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->component('offers/make'));
});

it('shows every buyer the same, and only what the rules allow', function (string $shows, ?int $count, ?int $best): void {
    $round = ($this->open)(['shows' => $shows]);
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    ($this->bid)($this->cat, $round, 650000)->assertSessionHasNoErrors();

    foreach ([$this->ben, $this->cat] as $who) {
        $this->actingAs($who)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('others.count', $count)->where('others.best', $best))->assertDontSee($who->is($this->ben) ? 'Cat Cole' : 'Ben Buyer');
    }

    $public = app(HomeOffers::class)->of($this->home->id, null);
    expect($public)->toMatchArray(['count' => $count, 'best' => $best, 'takes' => true, 'isMine' => false]);
    $this->get("/property/{$this->home->id}")->assertDontSee('Ben Buyer');
    // Ben hears of the other offer only when the rules say that people may know.
    expect(in_array('Someone else made an offer', ($this->alerts)($this->ben), true))->toBe($shows !== 'none');
})->with([['best', 2, 65000000], ['count', 2, null], ['none', null, null]]);

it('gives everyone more time after a late offer, for two hours at most', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    $this->travelTo($round->ends_at->subMinutes(4));
    ($this->bid)($this->cat, $round, 610000)->assertSessionHasNoErrors();
    expect($round->refresh()->ends_at->equalTo(now()->addMinutes(10)))->toBeTrue()->and(($this->alerts)($this->ben))->toContain('You have until 5:06 pm');
    $round->update(['ends_at' => $round->first_end->addMinutes(118)]);
    $this->travelTo($round->ends_at->subMinute());
    ($this->bid)($this->ben, $round, 620000)->assertSessionHasNoErrors();
    expect($round->refresh()->ends_at->equalTo($round->first_end->addHours(2)))->toBeTrue();
    $this->travelTo($round->ends_at);
    ($this->bid)($this->cat, $round, 700000)->assertSessionHasErrors('offer');
});

it('closes on time when that is the rule', function (): void {
    $round = ($this->open)(['late' => false]);
    $end = $round->ends_at;
    $this->travelTo($end->subSeconds(5));
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    expect($round->refresh()->ends_at->equalTo($end))->toBeTrue();
    $this->travelTo($end);
    ($this->bid)($this->cat, $round, 700000)->assertSessionHasErrors('offer');
    expect(app(Deal::class)->tick())->toBe(1)->and(app(Deal::class)->tick())->toBe(0);
    expect(($this->alerts)($this->mia))->toContain('Offers closed: 1 to choose from')->and(($this->alerts)($this->ben))->toContain('Offers are closed');
});

it('lets the seller say yes, tells every buyer, and starts again when it falls through', function (): void {
    app(Settings::class)->set('offers.agent-decides', false, 'test');
    ($this->sells)();
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    ($this->bid)($this->cat, $round, 650000);
    [$ben, $cat] = $round->offers()->get()->all();
    // The agent suggests, the seller decides.
    $this->actingAs($this->ann)->get('/offers')->assertInertia(fn ($page) => $page->has('rounds', 1)->has('homes', 0));
    $this->actingAs($this->mia)->post("/offers/{$round->id}/choose/{$ben->id}", ['how' => 'By phone'])->assertSessionHasErrors('offer');
    $this->post("/offers/{$round->id}/propose/{$ben->id}")->assertSessionHasNoErrors();
    expect(($this->alerts)($this->ann))->toContain('Your agent suggests an offer');
    $this->actingAs($this->ben)->post("/offers/{$round->id}/choose/{$ben->id}")->assertNotFound();
    $this->actingAs($this->ann)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->component('offers/board')->where('isSeller', true)->where('proposed', $ben->id));
    $this->post("/offers/{$round->id}/choose/{$ben->id}")->assertSessionHasNoErrors();
    expect($round->refresh()->status)->toBe('agreed')->and(($this->alerts)($this->cat))->toContain('The seller chose another offer');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->ben->email) && str_contains(implode(' ', $mail->letter->lines), 'not a contract yet'));

    $this->actingAs($this->mia)->post("/offers/{$round->id}/fell", ['reason' => 'The loan was refused.'])->assertSessionHasNoErrors();
    expect($round->refresh()->status)->toBe('open')->and($ben->refresh()->status)->toBe('out')->and($cat->refresh()->status)->toBe('in');
    $this->actingAs($this->ann)->post("/offers/{$round->id}/choose/{$cat->id}")->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/finish")->assertSessionHasNoErrors();
    expect($round->refresh()->status)->toBe('done')->and($cat->refresh()->status)->toBe('chosen');
});

it('keeps the promise that nobody is chosen before the end, and asks how the seller said yes', function (): void {
    app(Settings::class)->set('offers.agent-decides', false, 'test');
    $round = ($this->open)(['early' => false]);
    ($this->bid)($this->ben, $round, 600000);
    $offer = Offer::query()->sole();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/choose/{$offer->id}", ['how' => 'By email'])->assertSessionHasErrors('offer');
    $this->travelTo($round->ends_at->addMinute());
    $this->post("/offers/{$round->id}/choose/{$offer->id}")->assertSessionHasErrors('how');
    $this->post("/offers/{$round->id}/choose/{$offer->id}", ['how' => 'By email on 26 April'])->assertSessionHasNoErrors();
    expect(Step::query()->latest('id')->value('words'))->toContain('By email on 26 April');
});

it('can only give more time, and gives it to everyone at once', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    ($this->bid)($this->cat, $round, 610000);
    $this->actingAs($this->mia)->post("/offers/{$round->id}/later", ['day' => '2027-04-25', 'time' => '17:00'])->assertSessionHasErrors('day');
    $this->travelTo($round->ends_at->addHour());
    $this->post("/offers/{$round->id}/later", ['day' => '2027-04-28', 'time' => '12:00'])->assertSessionHasNoErrors();

    foreach ([$this->ben, $this->cat] as $who) {
        expect(($this->alerts)($who))->toContain('Give your last and best offer');
    }

    ($this->bid)($this->ben, $round, 640000)->assertSessionHasNoErrors();
});

it('takes an offer back for good', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    $this->post("/offers/{$round->id}/back")->assertSessionHasNoErrors();
    ($this->bid)($this->ben, $round, 700000)->assertSessionHasErrors('offer');
    expect(app(HomeOffers::class)->of($this->home->id, null))->toMatchArray(['count' => 0, 'best' => null]);
});

it('holds an offer from the browser of the seller out of the numbers until SRE looked', function (): void {
    app(Settings::class)->set('offers.hold-doubts', true, 'test');
    ($this->sells)();
    $round = ($this->open)();
    $this->mock(ShareTrail::class, fn ($mock) => $mock->shouldReceive('sharesDeviceWith')->andReturn([$this->ann->id])->getMock()->shouldIgnoreMissing());
    ($this->bid)($this->ben, $round, 900000)->assertSessionHasNoErrors();
    $offer = Offer::query()->sole();
    expect($offer->flag)->not->toBeNull()->and(app(HomeOffers::class)->of($this->home->id, null))->toMatchArray(['count' => 0, 'best' => null])->and(app(OffersWork::class)->waiting())->toHaveCount(1);
    $this->actingAs($this->ann)->post("/offers/{$round->id}/choose/{$offer->id}")->assertSessionHasErrors('offer');
    $this->actingAs($this->ben)->post("/admin/offers/check/{$offer->id}", ['ok' => true, 'reason' => 'It is me'])->assertNotFound();
    $this->actingAs($this->staff)->get('/admin/offers')->assertInertia(fn ($page) => $page->has('flagged', 1));
    $this->post("/admin/offers/check/{$offer->id}", ['ok' => true, 'reason' => 'They live together and called us.'])->assertSessionHasNoErrors();
    expect(app(HomeOffers::class)->of($this->home->id, null))->toMatchArray(['count' => 1, 'best' => 90000000]);
});

it('keeps ID private, writes down who opened it, and deletes it on time', function (): void {
    $round = ($this->open)(['id' => true]);
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasErrors('papers');
    ($this->bid)($this->ben, $round, 600000, ['papers' => [UploadedFile::fake()->create('licence.pdf', 40, 'application/pdf')]])->assertSessionHasNoErrors();
    // A better offer does not need it again.
    ($this->bid)($this->ben, $round, 610000)->assertSessionHasNoErrors();
    $offer = Offer::query()->sole();
    $path = $offer->id_files[0]['path'];
    expect(Storage::disk('local')->get($path))->not->toContain('%PDF');
    $this->actingAs($this->cat)->get("/offers/{$round->id}/papers/{$offer->id}/0")->assertNotFound();
    $this->actingAs($this->tom)->get("/offers/{$round->id}/papers/{$offer->id}/0")->assertNotFound();
    $this->actingAs($this->mia)->get("/offers/{$round->id}/papers/{$offer->id}/0")->assertOk();
    expect(Step::query()->where('kind', 'id-opened')->count())->toBe(1);
    $this->post("/offers/{$round->id}/stop", ['reason' => 'The seller keeps the home.'])->assertSessionHasNoErrors();
    $this->travel(89)->days();
    expect(app(Deal::class)->forget())->toBe(0);
    $this->travel(2)->days();
    expect(app(Deal::class)->forget())->toBe(1);
    Storage::disk('local')->assertMissing($path);
});

it('keeps a record that nobody can change, and prints it', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    expect(fn () => DB::transaction(fn () => Version::query()->update(['price' => 1])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => Step::query()->delete()))->toThrow(QueryException::class);
    $this->actingAs($this->ben)->get("/offers/{$round->id}/record")->assertNotFound();
    $this->actingAs($this->mia)->get("/offers/{$round->id}/record")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->staff)->get("/admin/offers/{$round->id}/record")->assertOk();
});

it('stops when the home leaves the market, and says nothing while it is off', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    app(Settings::class)->set('offers.advice', null, 'test');
    expect(app(HomeOffers::class)->of($this->home->id, null))->toBeNull();
    ($this->bid)($this->ben, $round, 610000)->assertNotFound();
    app(Settings::class)->set('offers.advice', 'Sample Lawyers', 'test');
    app(OnListingChanged::class)->handle(new RecordedEvent(['name' => 'listing.changed', 'payload' => ['listing_id' => $this->home->id, 'status' => 'withdrawn', 'fields' => ['status']]]));
    expect($round->refresh()->status)->toBe('stopped')->and(($this->alerts)($this->ben))->toContain('Offers for this home have stopped');
});

it('follows what SRE set for each state, and a round keeps its own rules', function (): void {
    DB::table('offer_states')->where('state', 'VIC')->update(['may_show_best' => false]);
    $this->actingAs($this->mia)->post('/offers', $this->set)->assertSessionHasErrors('shows');
    $this->actingAs($this->staff)->put('/admin/offers/states/VIC', ['open' => false, 'best' => true, 'note' => null])->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->post('/offers', $this->set)->assertSessionHasErrors('home');
    $this->actingAs($this->staff)->put('/admin/offers/states/VIC', ['open' => true, 'best' => true, 'note' => null])->assertSessionHasNoErrors();
    app(Settings::class)->set('offers.may-lower', true, 'test');
    app(Settings::class)->set('offers.may-return', true, 'test');
    $round = ($this->open)();
    // What changes later is for the next home.
    app(Settings::class)->set('offers.may-lower', false, 'test');
    app(Settings::class)->set('offers.may-return', false, 'test');
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    ($this->bid)($this->ben, $round, 590000)->assertSessionHasNoErrors();
    $this->post("/offers/{$round->id}/back")->assertSessionHasNoErrors();
    ($this->bid)($this->ben, $round, 580000)->assertSessionHasNoErrors();
    expect(Offer::query()->sole()->status)->toBe('in')->and(implode(' ', Rules::of($round, 'Australia/Melbourne')))->toContain('offer again until it closes');
});

it('keeps a draft in steps, shows it to nobody else, and opens it with everything', function (): void {
    $leo = User::factory()->create(['name' => 'Leo Helper', 'phone' => '0400 000 000']);
    $agency = Agency::query()->where('name', 'Bay Realty')->sole();
    $leo->forceFill(['last_role' => (string) app(People::class)->add($leo, Role::Staff, $agency, 'active')->id])->save();
    $at = "/offers/setup/{$this->home->id}";
    $legal = ['firm' => 'Bay Conveyancing', 'name' => 'Lee Wong', 'email' => 'lee@example.test', 'phone' => null, 'address' => null, 'reference' => 'F-114'];
    $this->actingAs($this->tom)->get($at)->assertNotFound();
    $this->actingAs($this->mia)->get($at)->assertInertia(fn ($page) => $page->component('offers/setup')->where('data', null)->where('agents', ['Mia Chen'])->where("team.{$leo->id}", 'Leo Helper'));
    // Half of it is fine for a draft. A stranger as a helper is not.
    $this->put($at, ['method' => 'interest', 'type' => 'serious', 'legal' => $legal])->assertSessionHasNoErrors();
    $this->put($at, ['helpers' => [$this->tom->id]])->assertSessionHasErrors('helpers.0');
    expect(DB::table('offer_plans')->value('data'))->not->toContain('Lee Wong');
    $this->get($at)->assertInertia(fn ($page) => $page->where('data.legal.name', 'Lee Wong'));
    $this->get('/offers')->assertInertia(fn ($page) => $page->has('plans', 1));
    $this->actingAs($leo)->get('/offers')->assertInertia(fn ($page) => $page->has('plans', 1)->has('rounds', 0));

    $round = ($this->open)(['method' => 'interest', 'type' => 'serious', 'helpers' => [$leo->id], 'legal' => $legal, 'startDay' => '2027-04-20', 'startTime' => '09:00', 'clock' => false]);
    expect(DB::table('offer_plans')->count())->toBe(0)->and($round->stage())->toBe('soon')->and($round->needs_id)->toBeTrue()->and($round->shows)->toBe('best');
    $this->get($at)->assertRedirect("/offers/{$round->id}");
    expect(($this->alerts)($leo))->toBe(['You look after the offers of a home']);
    $mine = ['papers' => [UploadedFile::fake()->image('id.jpg')]];
    ($this->bid)($this->ben, $round, 650000, $mine)->assertSessionHasErrors('offer');
    expect(app(HomeOffers::class)->of($this->home->id, null))->toMatchArray(['takes' => false, 'hasClock' => false, 'zone' => 'Australia/Melbourne']);

    $this->travelTo(CarbonImmutable::parse('2027-04-20 09:01', 'Australia/Melbourne'));
    ($this->bid)($this->ben, $round, 650000, $mine)->assertSessionHasErrors('legal.firm');
    ($this->bid)($this->ben, $round, 650000, [...$mine, 'legal' => ['name' => 'Kim Lawyer', 'firm' => null, 'email' => null, 'phone' => null]])->assertSessionHasNoErrors();
    // The helper sees and does what the agent does, for this home only.
    $this->actingAs($leo)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->component('offers/board')->where('offers.0.legal.name', 'Kim Lawyer')->where('legal.firm', 'Bay Conveyancing'));
    expect(($this->alerts)($leo))->toContain('New offer: $650,000');
    ($this->bid)($leo, $round, 660000, $mine)->assertSessionHasErrors('offer');
    // A buyer sees the conveyancer of the seller only after a yes.
    $this->actingAs($this->ben)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('mine.theirs', null)->missing('legal'));
    $this->actingAs($leo)->post("/offers/{$round->id}/choose/{$round->offers()->value('id')}", ['how' => 'By phone today'])->assertSessionHasNoErrors();
    $this->actingAs($this->ben)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('mine.theirs.name', 'Lee Wong'));
});

it('seals a tender, and takes a simple interest without terms or ID', function (): void {
    $round = ($this->open)(['method' => 'tender', 'type' => 'intent', 'id' => false]);
    expect($round->only(['shows', 'may_end_early', 'late_minutes']))->toBe(['shows' => 'none', 'may_end_early' => false, 'late_minutes' => 0]);
    $this->post("/offers/{$round->id}/stop", ['reason' => 'Another way']);

    $round = ($this->open)(['type' => 'interest', 'id' => true]);
    expect($round->needs_id)->toBeFalse();
    ($this->bid)($this->ben, $round, 600000, ['deposit' => null, 'days' => null, 'conditions' => ['finance']])->assertSessionHasNoErrors();
    expect($round->offers()->sole()->now())->deposit->toBe(10)->settle_days->toBe(60)->conditions->toBe([]);
});

it('starts the countdown after enough offers, and tells everyone the same time', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count', 'rank', 'values', 'clock'], 'public' => ['count'], 'label' => 'Last chance', 'starts' => ['offers' => 2, 'days' => 3, 'at' => '17:00']]]);
    expect($round->waits())->toBeTrue()->and(Rules::of($round, 'Australia/Melbourne'))->toContain('The countdown starts after 2 offers, and then runs 3 days. Everyone hears it at the same moment.');
    ($this->full)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    expect($round->refresh()->waits())->toBeTrue();
    ($this->full)($this->cat, $round, 650000)->assertSessionHasNoErrors();
    expect($round->refresh()->waits())->toBeFalse()->and($round->ends_at->setTimezone('Australia/Melbourne')->format('Y-m-d H:i'))->toBe('2027-04-22 17:00')->and(($this->alerts)($this->ben))->toContain('The countdown has started');
    // Ben sees his place and all prices. Someone who has not offered sees only how many.
    $this->actingAs($this->ben)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('mine.rank', ['place' => 2, 'of' => 2])->where('others.values', [65000000, 60000000])->where('round.label', 'Last chance'))->assertDontSee('Cat Cole');
    $this->actingAs($this->tom)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('others.count', 2)->where('others.values', null)->where('others.best', null)->where('others.clock', false));
    // The agent may also start it by hand.
    $this->travelTo($round->ends_at->subMinutes(50));
    $this->artisan('offers:clock');
    expect(($this->alerts)($this->ben))->toContain('Offers close in an hour');
});

it('reads the whole form, and says what is missing', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count'], 'public' => []]]);
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasErrors('more');
    ($this->full)($this->ben, $round, 600000, ['loan' => ['needs' => true, 'sum' => null, 'days' => null]])->assertSessionHasErrors(['more.loan.sum', 'more.loan.days']);
    ($this->full)($this->ben, $round, 600000, ['buyers' => [['for' => 'company', 'first' => 'Ben', 'last' => 'Buyer', 'email' => 'ben@bay.test', 'phone' => '0412 345 678', 'company' => null]]])->assertSessionHasErrors('more.buyers.0.company');
    ($this->full)($this->ben, $round, 600000, ['deposit' => ['sum' => 700000]])->assertSessionHasErrors('more.deposit.sum');
    ($this->full)($this->ben, $round, 600000, ['deposit' => ['sum' => 50000], 'loan' => ['needs' => true, 'spoke' => true, 'sum' => 400000, 'days' => 21]])->assertSessionHasNoErrors();
    $offer = Offer::query()->sole();
    expect($offer->now()->conditions)->toBe(['finance'])->and($offer->now()->toView())->toMatchArray(['depositCents' => 5_000_000, 'isFixed' => true])->and($offer->now()->inWords())->toContain('$50,000 deposit');
    // The table keeps the details unreadable, and only the hosts get them.
    expect((string) DB::table('offers')->value('details'))->not->toContain('0412');
    $this->actingAs($this->mia)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('offers.0.details.loan.sum', 400000)->where('offers.0.progress', 'received'));
});

it('keeps a draft for the buyer alone, and forgets it when the offer is sent', function (): void {
    $round = ($this->open)(['options' => ['buyers' => ['count'], 'public' => []]]);
    $this->actingAs($this->ben)->put("/offers/{$round->id}/draft", ['price' => 610000, 'more' => ['buyers' => [['for' => 'me', 'first' => 'Ben', 'phone' => '04']]]])->assertSessionHasNoErrors();
    $this->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('draft.price', 610000)->where('draft.more.buyers.0.phone', '04'));
    $this->actingAs($this->cat)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('draft', null));
    $this->actingAs($this->mia)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('unsent', 1)->missing('draft'));
    ($this->full)($this->ben, $round, 610000)->assertSessionHasNoErrors();
    expect(DB::table('offer_drafts')->count())->toBe(0);
    // A little more, with the same terms.
    $this->post("/offers/{$round->id}/raise", ['by' => 500])->assertSessionHasNoErrors();
    expect(Offer::query()->sole()->now()->price)->toBe(61_050_000);
});

it('tells the buyer where the agent is with the offer', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    ($this->bid)($this->cat, $round, 610000);
    [$ben, $cat] = Offer::query()->orderBy('id')->get()->all();
    $this->actingAs($this->tom)->post("/offers/{$round->id}/progress/{$ben->id}", ['to' => 'progressed'])->assertNotFound();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/progress/{$ben->id}", ['to' => 'incomplete'])->assertSessionHasErrors('words');
    $this->post("/offers/{$round->id}/progress/{$ben->id}", ['to' => 'incomplete', 'words' => 'Your ID is not clear.'])->assertSessionHasNoErrors();
    expect(($this->alerts)($this->ben))->toContain('Your offer needs something');
    // A better offer is looked at again.
    ($this->bid)($this->ben, $round, 620000)->assertSessionHasNoErrors();
    expect($ben->refresh()->progress)->toBe('received');
    $this->actingAs($this->mia)->post("/offers/{$round->id}/progress/{$cat->id}", ['to' => 'declined'])->assertSessionHasNoErrors();
    expect($cat->refresh()->status)->toBe('out');
    $this->post("/offers/{$round->id}/choose/{$cat->id}", ['how' => 'By email'])->assertSessionHasErrors('offer');
});

it('asks the agent for a code before a buyer is chosen, and marks the home as under offer', function (): void {
    app(Settings::class)->set('offers.code', true, 'test');
    app(Settings::class)->set('offers.agent-decides', false, 'test');
    $this->mock(MobileProof::class, function ($mock): void {
        $mock->shouldReceive('canAsk')->andReturn(true);
        $mock->shouldReceive('tidy')->andReturn('+61412345678');
        $mock->shouldReceive('send')->once();
        $mock->shouldReceive('check')->andReturnUsing(fn (string $for, string $phone, string $code): bool => $code === '123456');
    });
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    $offer = Offer::query()->sole();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/choose/{$offer->id}", ['how' => 'By email'])->assertSessionHasErrors('code');
    $this->post("/offers/{$round->id}/code/{$offer->id}")->assertSessionHasNoErrors();
    $this->post("/offers/{$round->id}/choose/{$offer->id}", ['how' => 'By email', 'code' => '000000'])->assertSessionHasErrors('code');
    $this->post("/offers/{$round->id}/choose/{$offer->id}", ['how' => 'By email', 'code' => '123456'])->assertSessionHasNoErrors();
    expect($this->home->refresh()->status->value)->toBe('under_offer');
    $this->post("/offers/{$round->id}/fell", ['reason' => 'The bank said no'])->assertSessionHasNoErrors();
    expect($this->home->refresh()->status->value)->toBe('active');
});

it('needs a plan once HQ sells one, and a plan of nothing is free', function (): void {
    $free = Product::query()->create(['kind' => Kind::Offers, 'name' => 'Offers for 30 days', 'position' => 1, 'is_on' => true, 'rule' => (new PackageRule(days: 30))->toArray()]);
    $free->prices()->create(['starts_on' => '2027-04-01', 'rows' => [['amount' => 0]]]);
    $land = Product::query()->create(['kind' => Kind::Offers, 'name' => 'For land', 'position' => 2, 'is_on' => true, 'rule' => (new PackageRule(days: 90, kinds: ['land']))->toArray()]);
    $land->prices()->create(['starts_on' => '2027-04-01', 'rows' => [['amount' => 7900]]]);
    $this->actingAs($this->mia)->post('/offers', $this->set)->assertSessionHasErrors('plan');
    $this->get("/offers/setup/{$this->home->id}")->assertInertia(fn ($page) => $page->has('plans', 1)->where('plans.0.price', 0)->where('pass', null));
    $this->post("/offers/setup/{$this->home->id}/plan", ['plan' => $land->id])->assertSessionHasErrors('plan');
    // A plan for a farm type of home, and one that is not sold any more, are not there.
    foreach ([new PackageRule(days: 30, types: ['Castle']), new PackageRule(days: 30, until: now()->subMinute()->toIso8601String())] as $at => $rule) {
        Product::query()->create(['kind' => Kind::Offers, 'name' => "Other {$at}", 'position' => 5, 'is_on' => true, 'rule' => $rule->toArray()])->prices()->create(['starts_on' => '2027-04-01', 'rows' => [['amount' => 0]]]);
    }
    $this->get("/offers/setup/{$this->home->id}")->assertInertia(fn ($page) => $page->has('plans', 1));
    $this->actingAs($this->tom)->post("/offers/setup/{$this->home->id}/plan", ['plan' => $free->id])->assertNotFound();
    $this->actingAs($this->mia)->post("/offers/setup/{$this->home->id}/plan", ['plan' => $free->id])->assertSessionHasNoErrors();
    ($this->open)();
    // A paid plan starts when the bill is paid, once, also when the news comes twice.
    $paid = new RecordedEvent(['name' => 'billing.paid', 'payload' => ['kind' => 'offers', 'bill' => 7, 'lines' => [['product' => $land->id, 'name' => 'For land', 'subject' => $this->home->id, 'amount' => 7900, 'credits' => 0, 'days' => 90, 'early' => false]]]]);
    app(OnPaid::class)->handle($paid);
    app(OnPaid::class)->handle($paid);
    expect(DB::table('offer_passes')->where('bill_id', 7)->count())->toBe(1);
});

it('keeps offers for the agent when HQ wants that, and the office still looks', function (): void {
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000);
    $boss = User::query()->where('name', 'Olive Owner')->firstOrFail();
    $boss->forceFill(['last_role' => (string) app(People::class)->add($boss, Role::Agency, Agency::query()->firstOrFail(), 'active')->id])->save();
    $offer = Offer::query()->sole();
    $this->actingAs($boss)->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('mayAct', true));
    app(Settings::class)->set('offers.by-agency', false, 'test');
    $this->get("/offers/{$round->id}")->assertInertia(fn ($page) => $page->where('mayAct', false)->has('offers', 1));
    $this->post("/offers/{$round->id}/progress/{$offer->id}", ['to' => 'progressed'])->assertSessionHas('message');
    expect($offer->refresh()->progress)->toBe('received');
    // The agent goes on as before.
    $this->actingAs($this->mia)->post("/offers/{$round->id}/progress/{$offer->id}", ['to' => 'progressed'])->assertSessionHasNoErrors();
    expect($offer->refresh()->progress)->toBe('progressed');
});

it('stops the countdown and lets it run on with the same time', function (): void {
    $round = ($this->open)(['late' => false]);
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    $this->post("/offers/{$round->id}/clock", ['to' => 'pause'])->assertNotFound();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/clock", ['to' => 'resume'])->assertSessionHasErrors();
    $this->post("/offers/{$round->id}/clock", ['to' => 'pause'])->assertSessionHasNoErrors();
    $this->post("/offers/{$round->id}/clock", ['to' => 'pause'])->assertSessionHasErrors();
    expect(($this->alerts)($this->ben))->toContain('The countdown is paused');
    // Long after the first end it still takes offers, and nobody lost time.
    $left = $round->refresh()->pausedFor();
    $this->travel(20)->days();
    ($this->full)($this->cat, $round, 640000)->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->post("/offers/{$round->id}/clock", ['to' => 'resume'])->assertSessionHasNoErrors();
    expect($round->refresh()->pausedFor())->toBeNull()->and($round->isEndless())->toBeFalse()->and((int) now()->diffInSeconds($round->ends_at))->toBe($left)->and(($this->alerts)($this->ben))->toContain('The countdown runs again');
});

it('ends the countdown, and offers go on until the seller has chosen', function (): void {
    $round = ($this->open)();
    $this->post("/offers/{$round->id}/clock", ['to' => 'none'])->assertSessionHasNoErrors();
    expect($round->refresh()->isEndless())->toBeTrue()->and($round->pausedFor())->toBeNull();
    $this->post("/offers/{$round->id}/clock", ['to' => 'none'])->assertSessionHasErrors();
    $this->travel(10)->days();
    ($this->full)($this->ben, $round, 600000)->assertSessionHasNoErrors();
});

it('shows an agent every campaign with its shares and offers, and finds one', function (): void {
    app(Features::class)->change('offers.campaigns', Audience::Everyone, 'test');
    $this->actingAs($this->mia)->get('/offers/campaigns')->assertInertia(fn ($page) => $page->component('offers/campaigns')->where('all', 0)->where('now.shares', 0));
    $path = '/property/1-bay-road-'.$this->home->id;
    DB::table('share_links')->insert(array_map(fn (User $who): array => ['token' => Str::random(10), 'user_id' => $who->id, 'path' => $path, 'title' => '1 Bay Road', 'created_at' => now()], [$this->ben, $this->cat]));
    // Only shared, no campaign yet.
    $this->get('/offers/campaigns')->assertInertia(fn ($page) => $page->where('now', ['promoted' => 1, 'shares' => 2, 'live' => 1, 'offers' => 0])->where('rows.0.state', 'shared')->where('rows.0.launch', null));
    $round = ($this->open)();
    ($this->bid)($this->ben, $round, 600000)->assertSessionHasNoErrors();
    ($this->bid)($this->cat, $round, 610000)->assertSessionHasNoErrors();
    $this->post("/offers/{$round->id}/back")->assertSessionHasNoErrors();
    // An offer that was taken back does not count.
    $this->actingAs($this->mia)->get('/offers/campaigns')->assertInertia(fn ($page) => $page->where('now.offers', 1)->where('rows.0.state', 'active')->where('rows.0.launch', '2027-04-19')->where('rows.0.ends', '2027-04-26'));
    $this->get('/offers/campaigns?state=ended')->assertInertia(fn ($page) => $page->has('rows', 0)->where('all', 1));
    $this->get('/offers/campaigns?q=bay&with=offers&from=2027-04-19&to=2027-04-19')->assertInertia(fn ($page) => $page->has('rows', 1));
    $this->get('/offers/campaigns?from=2027-04-20')->assertInertia(fn ($page) => $page->has('rows', 0));
    $this->get('/offers/campaigns?from=2027-04-20&to=2027-04-01')->assertSessionHasErrors('to');
    expect($this->get('/offers/campaigns/download')->assertOk()->streamedContent())->toContain('1 Bay Road')->toContain('Active');
    // Another agent sees none of it, and a buyer has no such page.
    $this->actingAs($this->tom)->get('/offers/campaigns')->assertInertia(fn ($page) => $page->where('all', 0));
    $this->actingAs($this->ben)->get('/offers/campaigns')->assertNotFound();
});

it('fills in the address from the profile, and keeps the first one that a buyer types', function (): void {
    $round = ($this->open)();
    $me = fn (User $who) => $this->actingAs($who)->get("/offers/{$round->id}")->assertOk()->inertiaProps('me.lives');
    expect($me($this->ben))->toBeNull();
    $lives = ['address' => '7 Hill Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212'];
    $buyer = fn (User $who, array $where): array => ['for' => 'me', 'first' => 'Ben', 'last' => 'Buyer', 'email' => $who->email, 'phone' => '0412 345 678', ...$where];
    ($this->full)($this->ben, $round, 650000, ['buyers' => [$buyer($this->ben, $lives)]])->assertSessionHasNoErrors();
    expect($me($this->ben))->toBe($lives)->and(AgentProfile::query()->find($this->ben->id)->address)->toBe('7 Hill Street, Lara VIC 3212');
    // The next address does not change the profile, and where a buyer lives never stands under an email.
    ($this->full)($this->ben, $round, 660000, ['buyers' => [$buyer($this->ben, [...$lives, 'address' => '9 Other Street'])]])->assertSessionHasNoErrors();
    expect($me($this->ben)['address'])->toBe('7 Hill Street')->and(app(Signatures::class)->of($this->ben->id)['address'])->toBeNull();
    AgentProfile::query()->updateOrCreate(['user_id' => $this->mia->id], ['address' => '1 Bay Road, Geelong VIC 3220']);
    expect(app(Signatures::class)->of($this->mia->id)['address'])->toBe('1 Bay Road, Geelong VIC 3220');
});

it('shows the time that is left on the card of a home, only where everybody may see it', function (): void {
    $round = ($this->open)();
    $ends = fn (): array => app(HomeOffers::class)->clocks([$this->home->id]);
    expect($ends())->toBe([$this->home->id => $round->ends_at->toIso8601String()]);
    $round->update(['has_clock' => false]);
    expect($ends())->toBe([]);
    $round->update(['has_clock' => true, 'options' => ['buyers' => ['clock'], 'public' => ['count']]]);
    expect($ends())->toBe([]);
    $round->update(['options' => ['buyers' => ['clock'], 'public' => ['clock']]]);
    expect($ends())->toHaveCount(1);
    $round->update(['ends_at' => now()->subMinute()]);
    expect($ends())->toBe([]);
});
