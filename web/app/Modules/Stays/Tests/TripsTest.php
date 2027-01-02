<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Stays\Nights;
use App\Modules\Stays\Report;
use App\Modules\Stays\Review;
use App\Modules\Stays\Reviews;
use App\Modules\Stays\Stay;
use App\Modules\Stays\StayTrip;
use App\Modules\Stays\Wish;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00', 'Australia/Sydney'));
    Mail::fake();

    foreach (['module.stays', 'inbox.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->emily = User::factory()->create(['name' => 'Emily Stone']);
    app(Memberships::class)->join($this->emily, Role::Host);
    $this->mia = User::factory()->create(['name' => 'Mia Holiday']);
    app(Memberships::class)->join($this->mia, Role::Guest);
    $this->stay = Stay::query()->create(['user_id' => $this->emily->id, 'slug' => 'garden', 'status' => 'live', 'title' => 'Garden', 'kind' => 'House', 'street_number' => '14', 'street' => 'Example Street', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'guests' => 4, 'prices' => ['1' => 200], 'cleaning' => 100, 'pays' => 'part', 'part' => 30, 'cancel' => 'week', 'site_link' => 'https://www.garden.com.au', 'guide' => ['way' => 'After the bakery', 'door' => 'Box code 4711', 'wifi' => 'Garden / sunshine']]);
    $this->book = fn (User $who, array $more = []) => $this->actingAs($who)->post('/trips', [...['stay' => 'garden', 'arrive' => '2027-01-15', 'leave' => '2027-01-18', 'guests' => 2, 'agree' => true], ...$more]);
    $this->alerts = fn (User $who): array => DB::table('alerts')->where('user_id', $who->id)->orderBy('id')->pluck('title')->all();
    $this->props = fn (string $path): array => $this->get($path)->assertOk()->viewData('page')['props'];
});

it('goes from a booking to the address, the chat and the way in', function (): void {
    $this->actingAs($this->mia)->get('/trips/new?stay=garden&arrive=2027-01-15&leave=2027-01-18&guests=2')->assertOk()->assertInertia(fn ($page) => $page->component('stays/booked')->where('ways', ['card' => false, 'home' => true])->where('price.total', 700));
    ($this->book)($this->mia, ['agree' => false])->assertSessionHasErrors('agree');
    ($this->book)($this->mia)->assertSessionHasNoErrors();
    ($this->book)($this->mia);
    $trip = StayTrip::query()->sole();
    expect($trip->status)->toBe('asked')->and($trip->total)->toBe(700)->and(($this->alerts)($this->emily))->toBe(['Mia wants to book Garden'])->and(($this->alerts)($this->mia))->toBe(['Emily has your booking'])->and(count(app(Nights::class)->taken($this->stay)))->toBe(3);
    $before = $this->get("/trips/{$trip->id}")->assertOk()->getContent();
    expect($before)->not->toContain('Example Street')->not->toContain('bakery')->not->toContain('4711');

    // Somebody else can neither see it nor say yes.
    $this->actingAs(User::factory()->create())->get("/trips/{$trip->id}")->assertNotFound();
    $this->actingAs($this->mia)->post("/host/guests/{$trip->id}", ['yes' => true])->assertNotFound();
    $this->actingAs($this->emily)->get('/host/guests')->assertOk()->assertInertia(fn ($page) => $page->where('trips.0.guest', 'Mia'));
    $this->post("/host/guests/{$trip->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect(app(Nights::class)->taken($this->stay))->toBe(['2027-01-15', '2027-01-16', '2027-01-17'])->and(($this->alerts)($this->mia))->toContain('You are booked');

    $sure = ($this->props)('/host/guests')['trips'][0];
    expect($sure['guest'])->toBe('Mia Holiday');
    $this->actingAs($this->mia);
    $page = ($this->props)("/trips/{$trip->id}");
    expect($page['stay']['address'])->toBe('14 Example Street, Torquay VIC 3228')->and($page['guide']['way'])->toBe('After the bakery')->and($page['guide']['door'])->toBeNull()->and($page['guide']['hasDoor'])->toBeTrue();

    // On the day before: a message, and how to get in.
    $this->travelTo(CarbonImmutable::parse('2027-01-14 10:00', 'Australia/Sydney'));
    $this->artisan('stays:trips')->assertSuccessful();
    $this->artisan('stays:trips');
    expect(array_count_values(($this->alerts)($this->mia))['Tomorrow you arrive'])->toBe(1)->and(($this->props)("/trips/{$trip->id}")['guide']['door'])->toBe('Box code 4711');
    expect(DB::table('stays')->value('guide'))->not->toContain('4711');
});

it('keeps the chat open until two days after they leave, and takes no bank numbers', function (): void {
    ($this->book)($this->mia);
    $trip = StayTrip::query()->sole();
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);
    $thread = $trip->refresh()->thread_id;
    $say = fn (User $who, string $words) => $this->actingAs($who)->postJson("/messages/{$thread}", ['words' => $words, 'key' => (string) Str::uuid()]);
    $say($this->mia, 'Is there a cot? Call me on 0412 345 678, we come on 15 01 2027.')->assertOk();
    $say($this->emily, 'Yes, there is.')->assertOk();
    $say($this->emily, 'Please pay to BSB 063-000 account 1234 5678')->assertStatus(422);
    $say($this->mia, 'My card is 4242 4242 4242 4242')->assertStatus(422);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Australia/Sydney'));
    $say($this->mia, 'We forgot a hat.')->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-01-22 10:00', 'Australia/Sydney'));
    $say($this->mia, 'And now?')->assertStatus(422);
    $this->actingAs($this->mia)->get("/messages/{$thread}")->assertOk()->assertInertia(fn ($page) => $page->where('thread.hasEnded', true));
});

it('confirms no two guests for one night, and opens the nights when one cancels', function (): void {
    $leo = User::factory()->create(['name' => 'Leo Marsh']);
    ($this->book)($this->mia);
    // The nights are kept while Emily decides.
    ($this->book)($leo, ['arrive' => '2027-01-17', 'leave' => '2027-01-19'])->assertSessionHasErrors('trip');
    ($this->book)($leo, ['arrive' => '2027-01-18', 'leave' => '2027-01-19'])->assertSessionHasNoErrors();
    [$one, $two] = StayTrip::query()->orderBy('id')->get()->all();
    $this->actingAs($this->emily)->post("/host/guests/{$one->id}", ['yes' => true]);
    $this->post("/host/guests/{$two->id}", ['yes' => false])->assertSessionHasErrors('words');
    $this->post("/host/guests/{$two->id}", ['yes' => false, 'words' => 'I need these days']);
    expect($two->refresh()->status)->toBe('refused')->and(($this->alerts)($leo))->toBe(['Emily has your booking', 'Emily cannot take you on these days'])->and(count(app(Nights::class)->taken($this->stay)))->toBe(3);
    // The nights are taken now, for the page and for a new guest.
    ($this->book)($leo, ['arrive' => '2027-01-16', 'leave' => '2027-01-17'])->assertSessionHasErrors('trip');
    $this->actingAs($this->mia)->post("/trips/{$one->id}/cancel")->assertSessionHasNoErrors();
    expect(app(Nights::class)->taken($this->stay))->toBe([])->and(($this->alerts)($this->emily))->toContain('Mia does not come');
    ($this->book)($this->emily)->assertSessionHasErrors('trip');
    ($this->book)($this->mia, ['guests' => 9])->assertSessionHasErrors('trip');
    // An agent or buyer who books stays what they are, and has their trips too.
    expect(app(Memberships::class)->owns($leo))->toBeNull()->and(DB::table('memberships')->where(['user_id' => $leo->id, 'role' => 'guest'])->count())->toBe(1);
});

it('asks the owner again after half a day, and lets the nights go after a day', function (): void {
    ($this->book)($this->mia);
    $this->travel(13)->hours();
    $this->artisan('stays:trips');
    $this->artisan('stays:trips');
    expect(($this->alerts)($this->emily))->toBe(['Mia wants to book Garden', 'Mia waits for your answer'])->and(count(app(Nights::class)->taken($this->stay)))->toBe(3);
    $this->travel(12)->hours();
    $this->artisan('stays:trips');
    $this->artisan('stays:trips');
    $trip = StayTrip::query()->sole();
    expect($trip->status)->toBe('refused')->and($trip->words)->toBeNull()->and(app(Nights::class)->taken($this->stay))->toBe([])->and(array_count_values(($this->alerts)($this->mia))['Emily did not answer in time'])->toBe(1);
    // A yes that comes too late changes nothing, and the guest may book again.
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);
    expect($trip->refresh()->status)->toBe('refused');
    ($this->book)($this->mia)->assertSessionHasNoErrors();
});

it('lets a guest choose between a card and the property, by the rules of the owner', function (): void {
    $key = 'sk_test_1';
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(function (string $service) use (&$key): ?array {
        return $service === 'stripe' ? ['secret_key' => $key] : null;
    });
    app(Features::class)->change('stays.pay-path', Audience::Everyone, 'test');
    DB::table('stay_accounts')->insert(['user_id' => $this->emily->id, 'stripe_id' => 'sample-1', 'is_ready' => true]);
    $heads = [];
    Http::fake(function ($request) use (&$heads) {
        $heads[] = [$request->header('Stripe-Account'), (int) ($request->data()['line_items'][0]['price_data']['unit_amount'] ?? 0)];

        return Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/1']);
    });
    $page = '/trips/new?stay=garden&arrive=2027-01-15&leave=2027-01-18&guests=2';
    $this->get($page)->assertInertia(fn ($page) => $page->where('ways', ['card' => true, 'home' => true])->where('price.now', 210)->where('signedIn', false));
    $this->get('/trips/in?stay=garden&arrive=2027-01-15&leave=2027-01-18&guests=2&way=home')->assertRedirect('/login')->assertSessionHas('url.intended', url("{$page}&way=home"));
    $this->get('/trips/in?stay=garden&new=1')->assertRedirect('/join?role=guest');
    $this->actingAs($this->mia)->get('/trips/in?stay=garden&arrive=2027-01-15&leave=2027-01-18&guests=2&way=home&other=1')->assertRedirect(url("{$page}&way=home"));

    // All now, with 5% off the nights. At the property it is the whole price.
    $this->stay->update(['pays' => 'now', 'part' => null, 'now_off' => 5]);
    ($this->book)($this->mia, ['pay' => true]);
    // A made-up owner has no account of their own, so our own test account takes the test card.
    expect($heads)->toBe([[[], 67000]])->and(StayTrip::query()->sole()->total)->toBe(670);
    StayTrip::query()->delete();
    ($this->book)($this->mia)->assertSessionHasNoErrors();
    expect(StayTrip::query()->sole()->total)->toBe(700);
    StayTrip::query()->delete();

    // Only by card.
    $this->stay->update(['pay_at_home' => false]);
    $this->get($page)->assertInertia(fn ($page) => $page->where('ways', ['card' => true, 'home' => false]));
    ($this->book)($this->mia)->assertSessionHasErrors('trip');

    // With real keys a made-up owner takes no money, and then the property is the way.
    $key = 'sk_live_1';
    $this->get($page)->assertInertia(fn ($page) => $page->where('ways', ['card' => false, 'home' => true]));
    ($this->book)($this->mia, ['pay' => true])->assertSessionHasErrors('trip');
});

it('lets a guest pay the owner on Stripe, and comes back booked', function (): void {
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1'] : null);
    app(Features::class)->change('stays.pay-path', Audience::Everyone, 'test');
    $this->state = ['status' => 'open', 'payment_status' => 'unpaid'];
    $this->sent = [];
    Http::fake(function ($request) {
        $path = str_replace('https://api.stripe.com/v1/', '', $request->url());
        $this->sent[] = [$path, $request->header('Stripe-Account')[0] ?? null, $request->data()];

        return match (true) {
            $path === 'accounts' => Http::response(['id' => 'acct_emily']), $path === 'account_links' => Http::response(['url' => 'https://connect.stripe.com/setup/1']), $path === 'accounts/acct_emily' => Http::response(['charges_enabled' => true]),
            $path === 'checkout/sessions' => Http::response(['id' => 'cs_'.$request->data()['client_reference_id'], 'url' => 'https://checkout.stripe.com/c/1']),
            str_ends_with($path, '/expire') => Http::response(['status' => 'expired']),
            default => Http::response([...$this->state, 'client_reference_id' => 'stay-trip-'.StayTrip::query()->max('id'), 'currency' => 'aud', 'amount_total' => 21000]),
        };
    });
    $this->actingAs($this->emily)->post('/host/guests/stripe');
    $this->get('/host/guests?stripe=back')->assertInertia(fn ($page) => $page->where('stripe', 'ready'));
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    [, $account, $data] = collect($this->sent)->firstWhere(0, 'checkout/sessions');
    // $700 all in, 30% now. In the owner's account, and nothing for SRE.
    expect($account)->toBe('acct_emily')->and((int) $data['line_items'][0]['price_data']['unit_amount'])->toBe(21000)->and(json_encode($data))->not->toContain('application_fee')->and($trip->status)->toBe('paying');

    // While Mia pays, nobody else can take the nights. An address of ours with "paid" in it proves nothing.
    $leo = User::factory()->create();
    ($this->book)($leo)->assertSessionHasErrors('trip');
    $this->actingAs($this->mia)->get("/trips/{$trip->id}?paid=1")->assertRedirect();
    expect($trip->refresh()->status)->toBe('paying');

    $this->state = ['status' => 'complete', 'payment_status' => 'paid'];
    $this->get("/trips/{$trip->id}?paid=1")->assertOk();
    expect($trip->refresh()->status)->toBe('confirmed')->and($trip->paid)->toBe(21000)->and(($this->alerts)($this->emily))->toContain('Mia booked and paid')->and(count(app(Nights::class)->taken($this->stay)))->toBe(3);
});

it('lets the nights go when nobody paid, and finds a guest who paid and did not come back', function (string $status, string $paid, int $nights): void {
    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(['secret_key' => 'sk_test_1']);
    app(Features::class)->change('stays.pay-path', Audience::Everyone, 'test');
    DB::table('stay_accounts')->insert(['user_id' => $this->emily->id, 'stripe_id' => 'acct_emily', 'is_ready' => true]);
    Http::fake(fn ($request) => str_ends_with($request->url(), '/sessions') ? Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/1']) : Http::response(['status' => $status, 'payment_status' => $paid, 'client_reference_id' => 'stay-trip-'.StayTrip::query()->max('id'), 'currency' => 'aud', 'amount_total' => 21000]));
    ($this->book)($this->mia, ['pay' => true]);
    expect(count(app(Nights::class)->taken($this->stay)))->toBe(3);
    $this->travel(40)->minutes();
    $this->artisan('stays:trips');
    expect(count(app(Nights::class)->taken($this->stay)))->toBe($nights)->and(StayTrip::query()->where('status', 'paying')->count())->toBe(0);
})->with([['expired', 'unpaid', 0], ['complete', 'paid', 3]]);

it('frees the nights at once when the guest comes back from Stripe without paying', function (string $way): void {
    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(['secret_key' => 'sk_test_1']);
    app(Features::class)->change('stays.pay-path', Audience::Everyone, 'test');
    DB::table('stay_accounts')->insert(['user_id' => $this->emily->id, 'stripe_id' => 'acct_emily', 'is_ready' => true]);
    $this->closed = 0;
    $this->state = ['status' => 'open', 'payment_status' => 'unpaid'];
    Http::fake(function ($request) {
        if (str_ends_with($request->url(), '/expire')) {
            $this->closed++;

            return Http::response(['status' => 'expired']);
        }

        return str_ends_with($request->url(), '/sessions') ? Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/1']) : Http::response([...$this->state, 'client_reference_id' => 'stay-trip-'.StayTrip::query()->max('id'), 'currency' => 'aud', 'amount_total' => 21000]);
    });
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    Http::assertSent(fn ($request): bool => ($request->data()['cancel_url'] ?? '') === url("/trips/{$trip->id}/back"));
    $form = '/trips/new?'.http_build_query(['stay' => $this->stay->slug, 'arrive' => $trip->arrive->toDateString(), 'leave' => $trip->leave->toDateString(), 'guests' => $trip->guests]);

    // Somebody else can neither free the nights nor see them free.
    $leo = User::factory()->create();
    $this->actingAs($leo)->get("/trips/{$trip->id}/back")->assertRedirect('/stays');
    $this->get($form)->assertInertia(fn ($page) => $page->where('isFree', false));

    if ($way === 'paid') {
        $this->state = ['status' => 'complete', 'payment_status' => 'paid'];
        $this->actingAs($this->mia)->get("/trips/{$trip->id}/back")->assertRedirect("/trips/{$trip->id}");
        expect($trip->refresh()->status)->toBe('confirmed')->and($this->closed)->toBe(0);

        return;
    }

    $way === 'stripe' ? $this->actingAs($this->mia)->get("/trips/{$trip->id}/back")->assertRedirect($form)->assertSessionHas('message') : $this->actingAs($this->mia)->get($form)->assertInertia(fn ($page) => $page->where('isFree', true));
    expect(StayTrip::query()->count())->toBe(0)->and($this->closed)->toBe(1)->and(app(Nights::class)->taken($this->stay))->toBe([]);
    $this->actingAs($this->mia)->get("/trips/{$trip->id}/back")->assertRedirect('/stays');
    $this->actingAs($leo)->get($form)->assertInertia(fn ($page) => $page->where('isFree', true));
})->with(['the button of Stripe' => 'stripe', 'the button of the browser' => 'browser', 'paid after all' => 'paid']);

it('closes the chat of a stay that is over', function (): void {
    ($this->book)($this->mia);
    $trip = StayTrip::query()->sole();
    $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00', 'Australia/Sydney'));
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect($trip->refresh()->status)->toBe('confirmed')->and(DB::table('threads')->where('id', $trip->thread_id)->value('ends_at'))->not->toBeNull();
});

it('keeps both reviews closed until both wrote, and only for a real stay', function (): void {
    ($this->book)($this->mia);
    $trip = StayTrip::query()->sole();
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);
    $say = fn (User $who, array $more = []) => $this->actingAs($who)->post($who->is($this->mia) ? "/trips/{$trip->id}/review" : "/host/guests/{$trip->id}/review", [...['stars' => 5, 'words' => 'Warm pool'], ...$more]);
    $shown = fn (): array => array_column($this->get('/stays/garden')->viewData('page')['props']['reviews'], 'words');
    $say($this->mia)->assertStatus(409);
    $this->travelTo(CarbonImmutable::parse('2027-01-19 10:00', 'Australia/Sydney'));
    $this->artisan('stays:trips');
    expect(($this->alerts)($this->mia))->toContain('How was Garden?')->and(($this->alerts)($this->emily))->toContain('How was Mia as a guest?');
    $say($this->mia, ['stars' => 6])->assertSessionHasErrors('stars');
    $say($this->mia)->assertSessionHasNoErrors();
    $say($this->mia)->assertStatus(409);
    expect($shown())->toBe([])->and(($this->alerts)($this->emily))->not->toContain('Mia wrote about Garden');
    $say(User::factory()->create())->assertNotFound();
    $say($this->emily, ['stars' => 4, 'words' => 'Left it clean'])->assertSessionHasNoErrors();
    expect($shown())->toBe(['Warm pool'])->and(app(Reviews::class)->stars([$this->stay->id]))->toBe([$this->stay->id => ['average' => 5.0, 'count' => 1]]);
    // What the owner says about a guest is for the guest and for other owners, never for the page.
    expect($this->get('/stays/garden')->getContent())->not->toContain('Left it clean');
    $this->actingAs($this->mia)->get("/trips/{$trip->id}")->assertInertia(fn ($page) => $page->where('review.theirs.words', 'Left it clean')->where('review.mayWrite', false));

    $id = Review::query()->where('side', 'guest')->value('id');
    $this->actingAs($this->mia)->post("/host/reviews/{$id}/answer", ['answer' => 'Not mine'])->assertNotFound();
    $this->actingAs($this->emily)->post("/host/reviews/{$id}/answer", ['answer' => 'Come again'])->assertSessionHasNoErrors();
    $this->post("/host/reviews/{$id}/answer", ['answer' => 'Once more'])->assertStatus(409);
});

it('shows one review alone when the time is over', function (): void {
    ($this->book)($this->mia);
    $trip = StayTrip::query()->sole();
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Australia/Sydney'));
    $this->actingAs($this->mia)->post("/trips/{$trip->id}/review", ['stars' => 2, 'words' => 'Cold water', 'friends' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Australia/Sydney'));
    $this->artisan('stays:trips');
    expect(Review::open()->count())->toBe(0);
    $this->travelTo(CarbonImmutable::parse('2027-02-02 10:00', 'Australia/Sydney'));
    $this->artisan('stays:trips');
    expect(Review::open()->count())->toBe(1);
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}/review", ['stars' => 1])->assertStatus(409);

    // Somebody whom Mia introduced sees that she was there. Nobody else does.
    $friend = User::factory()->create(['introduced_by' => $this->mia->id]);
    expect(app(Reviews::class)->friends($friend, [$this->stay->id]))->toBe([$this->stay->id => ['Mia']])->and(app(Reviews::class)->friends(User::factory()->create(), [$this->stay->id]))->toBe([])->and(app(Reviews::class)->friends(null, [$this->stay->id]))->toBe([]);

    // An owner cannot get rid of a bad review. SRE takes one off only for one of four reasons.
    $review = Review::query()->sole();
    $this->actingAs($this->emily)->postJson("/report/stay-review/{$review->id}", ['why' => 'bad'])->assertStatus(422);
    $this->postJson("/report/stay-review/{$review->id}", ['why' => 'fake'])->assertOk();
    $ann = User::factory()->create();
    $ann->forceFill(['is_staff' => true])->save();
    $report = Report::query()->sole();
    $this->actingAs($ann)->post("/admin/stays/reports/{$report->id}", ['off' => true, 'reason' => 'It is bad for them'])->assertSessionHasErrors('reason');
    $this->post("/admin/stays/reports/{$report->id}", ['off' => false])->assertSessionHasNoErrors();
    expect(Review::open()->count())->toBe(1)->and($this->stay->refresh()->status)->toBe('live');
    $this->actingAs($this->emily)->postJson("/report/stay-review/{$review->id}", ['why' => 'private'])->assertOk();
    $this->actingAs($ann)->post('/admin/stays/reports/'.Report::query()->whereNull('done_at')->value('id'), ['off' => true, 'reason' => 'private']);
    expect(Review::open()->count())->toBe(0)->and(($this->alerts)($this->mia))->toContain('We took your review off');
});

/** Stripe as it answers us, with what we sent in $this->sent. */
function stripeForStays(object $test): void
{
    $keys = Mockery::mock(Credentials::class);
    $keys->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1'] : null);
    app()->instance(Credentials::class, $keys);
    app(Features::class)->change('stays.pay-path', Audience::Everyone, 'test');
    DB::table('stay_accounts')->insert(['user_id' => $test->emily->id, 'stripe_id' => 'acct_emily', 'is_ready' => true]);
    $test->sent = [];
    $test->cents = [];
    $test->refunds = true;
    Http::fake(function ($request) use ($test) {
        $path = Str::after($request->url(), 'https://api.stripe.com/v1/');
        $test->sent[] = [$path, $request->data()];

        if ($path === 'refunds') {
            return $test->refunds ? Http::response(['id' => 're_1']) : Http::response(['error' => ['message' => 'no money']], 400);
        }

        if ($path === 'checkout/sessions') {
            $id = 'cs_'.(count($test->cents) + 1);
            $test->cents[$id] = (int) $request->data()['line_items'][0]['price_data']['unit_amount'];

            return Http::response(['id' => $id, 'url' => 'https://checkout.stripe.com/c/1']);
        }

        $id = Str::after($path, 'checkout/sessions/');

        return Http::response(['status' => 'complete', 'payment_status' => 'paid', 'client_reference_id' => 'stay-trip-'.StayTrip::query()->whereNull('extends_id')->max('id'), 'currency' => 'aud', 'amount_total' => $test->cents[$id] ?? 0, 'payment_intent' => "pi_{$id}"]);
    });
}

it('opens the chat with the payment, takes the rest by card, and sends all of it back when the owner cancels', function (): void {
    stripeForStays($this);
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    expect(($this->props)("/trips/{$trip->id}")['trip'])->toMatchArray(['status' => 'confirmed', 'paid' => 21000, 'rest' => 49000])->and($trip->refresh()->thread_id)->not->toBeNull();
    $this->post("/trips/{$trip->id}/pay")->assertRedirect('https://checkout.stripe.com/c/1');
    expect(($this->props)("/trips/{$trip->id}?paid=1")['trip'])->toMatchArray(['paid' => 70000, 'rest' => 0])->and(($this->alerts)($this->emily))->toContain('Mia paid $490');
    $this->get("/trips/{$trip->id}");
    $this->post("/trips/{$trip->id}/pay")->assertSessionHasErrors('pay');
    expect($trip->refresh()->paid)->toBe(70000);

    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}/cancel")->assertSessionHasErrors('words');
    expect($trip->refresh()->status)->toBe('confirmed');
    $this->post("/host/guests/{$trip->id}/cancel", ['words' => 'A pipe broke'])->assertSessionHasNoErrors();
    $back = array_values(array_filter($this->sent, fn (array $one): bool => $one[0] === 'refunds'));
    expect(array_map(fn (array $one): array => [$one[1]['payment_intent'], (int) $one[1]['amount']], $back))->toBe([['pi_cs_2', 49000], ['pi_cs_1', 21000]])
        ->and(($this->alerts)($this->mia))->toContain('Emily cancelled your stay', 'Emily gave back $700')->and(app(Nights::class)->taken($this->stay))->toBe([]);
    // Nothing is left, so nothing goes twice.
    $this->post("/host/guests/{$trip->id}/back", ['dollars' => '1'])->assertSessionHasErrors('dollars');
    $this->actingAs($this->mia);
    expect(($this->props)("/trips/{$trip->id}")['trip'])->toMatchArray(['words' => 'A pipe broke', 'endedByOwner' => true, 'kept' => 0, 'paid' => 70000]);
});

it('tells the owner what goes back by the rule when a guest cancels, and keeps trying when Stripe says no', function (): void {
    stripeForStays($this);
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    $this->get("/trips/{$trip->id}");
    $this->post("/host/guests/{$trip->id}/back", ['dollars' => '210'])->assertNotFound();
    $this->post("/trips/{$trip->id}/cancel");
    $this->actingAs($this->emily);
    // Eleven days before, and the rule says seven.
    expect(($this->props)('/host/guests')['trips'][0])->toMatchArray(['status' => 'cancelled', 'kept' => 21000, 'byRule' => 21000]);
    $this->refunds = false;
    $this->post("/host/guests/{$trip->id}/back", ['dollars' => '210'])->assertSessionHasErrors('dollars');
    $this->refunds = true;
    $this->post("/host/guests/{$trip->id}/back", ['dollars' => '211'])->assertSessionHasErrors('dollars');
    $this->post("/host/guests/{$trip->id}/back", ['dollars' => '100.50'])->assertSessionHasNoErrors();
    expect(($this->props)('/host/guests')['trips'][0]['kept'])->toBe(10950)->and(($this->alerts)($this->mia))->toContain('Emily gave back $100.50');
});

it('gives nothing back by the rule when it is too late', function (): void {
    stripeForStays($this);
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    $this->get("/trips/{$trip->id}");
    $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00', 'Australia/Sydney'));
    $this->post("/trips/{$trip->id}/cancel");
    $this->actingAs($this->emily);
    expect(($this->props)('/host/guests')['trips'][0]['byRule'])->toBe(0);
});

it('lets a guest stay longer when the nights are free and the owner says yes', function (): void {
    $leo = User::factory()->create(['name' => 'Leo Marsh']);
    ($this->book)($this->mia);
    ($this->book)($leo, ['arrive' => '2027-01-20', 'leave' => '2027-01-22']);
    [$trip, $next] = StayTrip::query()->orderBy('id')->get()->all();
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);
    $this->travelTo(CarbonImmutable::parse('2027-01-16 10:00', 'Australia/Sydney'));
    $this->actingAs($this->mia);
    $longer = ($this->props)("/trips/{$trip->id}")['longer'];
    expect($longer['until'])->toBe('2027-01-20')->and((array) $longer['prices'])->toBe(['2027-01-19' => 200, '2027-01-20' => 400])->and($longer['isOpenEnd'])->toBeFalse();
    $ask = fn (string $day) => $this->post("/trips/{$trip->id}/longer", ['leave' => $day]);
    $ask('2027-01-21')->assertSessionHasErrors('leave');
    $ask('2027-01-18')->assertSessionHasErrors('leave');
    $ask('2027-01-20')->assertSessionHasNoErrors();
    $ask('2027-01-19')->assertSessionHasErrors('leave');
    $more = StayTrip::query()->where('extends_id', $trip->id)->sole();
    expect(($this->alerts)($this->emily))->toContain('Mia wants to stay longer')->and($trip->refresh()->leave->toDateString())->toBe('2027-01-18');
    $this->get("/trips/{$more->id}")->assertRedirect("/trips/{$trip->id}");

    $this->actingAs($this->emily)->post("/host/guests/{$more->id}", ['yes' => true])->assertSessionHasNoErrors();
    expect($trip->refresh()->leave->toDateString())->toBe('2027-01-20')->and($trip->total)->toBe(1100)->and($more->refresh()->status)->toBe('joined')->and(($this->alerts)($this->mia))->toContain('You can stay longer')
        ->and(app(Nights::class)->taken($this->stay))->toBe(['2027-01-16', '2027-01-17', '2027-01-18', '2027-01-19', '2027-01-20', '2027-01-21']);
    // The chat is open until two days after the new day, and the next guest keeps the nights.
    $this->travelTo(CarbonImmutable::parse('2027-01-21 10:00', 'Australia/Sydney'));
    $this->actingAs($this->mia)->postJson("/messages/{$trip->thread_id}", ['words' => 'Thank you', 'key' => (string) Str::uuid()])->assertOk();
    expect($next->refresh()->arrive->toDateString())->toBe('2027-01-20')->and(($this->props)('/trips')['trips'])->toHaveCount(1);
});

it('leaves the stay as it is after a no, and says when another guest comes', function (): void {
    ($this->book)($this->mia);
    $trip = StayTrip::query()->sole();
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);
    $this->actingAs($this->mia)->post("/trips/{$trip->id}/longer", ['leave' => '2027-01-19']);
    $more = StayTrip::query()->whereNotNull('extends_id')->sole();
    $this->actingAs($this->emily)->post("/host/guests/{$more->id}", ['yes' => false, 'words' => 'The cleaner comes']);
    expect(($this->alerts)($this->mia))->toContain('Emily cannot let you stay longer')->and($trip->refresh()->leave->toDateString())->toBe('2027-01-18')->and(count(app(Nights::class)->taken($this->stay)))->toBe(3);
    ($this->book)(User::factory()->create(), ['arrive' => '2027-01-18', 'leave' => '2027-01-20'])->assertSessionHasNoErrors();
    $this->actingAs($this->mia);
    expect((array) ($this->props)("/trips/{$trip->id}")['longer']['prices'])->toBe([]);
    $this->actingAs(User::factory()->create())->post("/trips/{$trip->id}/longer", ['leave' => '2027-01-19'])->assertNotFound();
});

/** Mia has a booking from 15 to 18 January that Emily confirmed. */
function sureTrip(object $test): StayTrip
{
    ($test->book)($test->mia);
    $trip = StayTrip::query()->sole();
    $test->actingAs($test->emily)->post("/host/guests/{$trip->id}", ['yes' => true]);

    return $trip->refresh();
}

it('asks to come early and to leave late, and only a yes changes the price', function (): void {
    $this->stay->update(['early_from' => '12:00', 'early_price' => 40, 'late_until' => '14:00', 'late_price' => 50]);
    $trip = sureTrip($this);
    $this->actingAs($this->mia)->post("/trips/{$trip->id}/wish", ['kind' => 'early'])->assertSessionHasNoErrors();
    $this->post("/trips/{$trip->id}/wish", ['kind' => 'early'])->assertSessionHasErrors('wish');
    $this->post("/trips/{$trip->id}/wish", ['kind' => 'late']);
    [$early, $late] = Wish::query()->orderBy('id')->get()->all();
    expect(($this->alerts)($this->emily))->toContain('Mia asks: arrive at 12:00')->and($trip->refresh()->total)->toBe(700);
    $this->post("/host/wishes/{$early->id}", ['yes' => true])->assertNotFound();

    $this->actingAs($this->emily);
    expect(($this->props)('/host/guests')['wishes'])->toHaveCount(2);
    $this->post("/host/wishes/{$early->id}", ['yes' => false, 'words' => 'The cleaner is there'])->assertSessionHasNoErrors();
    $this->post("/host/wishes/{$late->id}", ['yes' => true])->assertSessionHasNoErrors();
    // The guest reads the no and the reason with the trip, until the next question.
    $answers = fn (): array => $this->actingAs($this->mia)->get("/trips/{$trip->id}")->viewData('page')['props']['answers'];
    expect($answers())->toHaveKeys(['early'])->not->toHaveKey('late')->and($answers()['early'])->toMatchArray(['why' => 'The cleaner is there', 'isLate' => false]);
    $this->actingAs($this->emily);
    expect($trip->refresh()->only(['early_at', 'late_at', 'total']))->toBe(['early_at' => null, 'late_at' => '14:00', 'total' => 750])->and(($this->alerts)($this->mia))->toContain('Emily says no this time', 'Emily says yes');
    $this->post("/host/wishes/{$late->id}", ['yes' => true]);
    expect($trip->refresh()->total)->toBe(750);

    // After a no the guest may ask once more. Nobody answers, so it ends by itself.
    $this->actingAs($this->mia)->post("/trips/{$trip->id}/wish", ['kind' => 'early'])->assertSessionHasNoErrors();
    $this->travel(25)->hours();
    $this->artisan('stays:trips');
    expect(Wish::query()->latest('id')->value('status'))->toBe('gone')->and(($this->alerts)($this->mia))->toContain('Emily did not answer in time');
    $this->stay->update(['early_price' => null]);
    $this->post("/trips/{$trip->id}/wish", ['kind' => 'early'])->assertSessionHasErrors('wish');
});

it('moves a stay to other free days, keeps both until the answer, and gives back what was paid too much', function (): void {
    stripeForStays($this);
    $this->stay->update(['pays' => 'now', 'part' => null]);
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    $this->get("/trips/{$trip->id}");
    $leo = User::factory()->create(['name' => 'Leo Marsh']);
    ($this->book)($leo, ['arrive' => '2027-01-22', 'leave' => '2027-01-24']);
    $this->actingAs($this->mia);
    $this->getJson("/trips/{$trip->id}/price?arrive=2027-01-21&leave=2027-01-23")->assertJson(['why' => 'Some of these nights are taken. Please choose other days.', 'extra' => null]);
    // One night less, over nights that are partly the old ones.
    $this->getJson("/trips/{$trip->id}/price?arrive=2027-01-17&leave=2027-01-19")->assertJson(['why' => null, 'extra' => -200]);
    $this->post("/trips/{$trip->id}/wish", ['kind' => 'dates', 'arrive' => '2027-01-21', 'leave' => '2027-01-23'])->assertSessionHasErrors('wish');
    $this->post("/trips/{$trip->id}/wish", ['kind' => 'dates', 'arrive' => '2027-01-17', 'leave' => '2027-01-19'])->assertSessionHasNoErrors();
    $this->post("/trips/{$trip->id}/longer", ['leave' => '2027-01-19'])->assertSessionHasErrors('leave');
    expect(app(Nights::class)->taken($this->stay))->toBe(['2027-01-15', '2027-01-16', '2027-01-17', '2027-01-18', '2027-01-22', '2027-01-23']);
    $wish = Wish::query()->sole();
    $this->post("/trips/{$trip->id}/wish/{$wish->id}/back");
    // Taken back by the guest: nobody said no.
    $this->get("/trips/{$trip->id}")->assertInertia(fn ($page) => $page->where('answers', []));
    expect(app(Nights::class)->taken($this->stay))->not->toContain('2027-01-18');

    $this->post("/trips/{$trip->id}/wish", ['kind' => 'dates', 'arrive' => '2027-01-17', 'leave' => '2027-01-19']);
    $this->actingAs($this->emily)->post('/host/wishes/'.Wish::query()->max('id'), ['yes' => true])->assertSessionHasNoErrors();
    expect($trip->refresh()->arrive->toDateString())->toBe('2027-01-17')->and($trip->total)->toBe(500)->and(app(Nights::class)->taken($this->stay))->toBe(['2027-01-17', '2027-01-18', '2027-01-22', '2027-01-23'])
        ->and(($this->alerts)($this->mia))->toContain('Emily says yes', 'Emily gave back $200');
    $this->actingAs($this->mia);
    expect(($this->props)("/trips/{$trip->id}")['trip'])->toMatchArray(['rest' => 0, 'kept' => 50000]);
});

it('reminds about the rest a week before, and says goodbye on the last evening', function (): void {
    stripeForStays($this);
    $this->stay->update(['guide' => ['out' => 'Keys in the box']]);
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    $this->get("/trips/{$trip->id}");
    $this->artisan('stays:trips');
    expect(($this->alerts)($this->mia))->not->toContain('$490 left to pay');
    $this->travelTo(CarbonImmutable::parse('2027-01-08 10:00', 'Australia/Sydney'));
    $this->artisan('stays:trips');
    $this->artisan('stays:trips');
    expect(array_count_values(($this->alerts)($this->mia))['$490 left to pay'])->toBe(1)->and(($this->props)("/trips/{$trip->id}")['guide']['out'])->toBeNull();
    $this->travelTo(CarbonImmutable::parse('2027-01-17 18:00', 'Australia/Sydney'));
    $this->artisan('stays:trips');
    $this->artisan('stays:trips');
    expect(array_count_values(($this->alerts)($this->mia))['Tomorrow you leave'])->toBe(1)->and(($this->props)("/trips/{$trip->id}")['guide']['out'])->toBe('Keys in the box');
});

it('tells the owner at once when something is wrong, and SRE when nobody solves it', function (): void {
    $trip = sureTrip($this);
    $this->actingAs($this->mia)->post("/trips/{$trip->id}/problem", ['why' => 'broken', 'words' => 'No hot water'])->assertStatus(409);
    $this->travelTo(CarbonImmutable::parse('2027-01-15 18:00', 'Australia/Sydney'));
    $this->post("/trips/{$trip->id}/problem", ['why' => 'broken', 'words' => 'x'])->assertSessionHasErrors('words');
    $this->post("/trips/{$trip->id}/problem", ['why' => 'broken', 'words' => 'No hot water', 'files' => [UploadedFile::fake()->image('tap.jpg', 400, 300)]])->assertSessionHasNoErrors();
    expect(DB::table('thread_messages')->where('thread_id', $trip->thread_id)->latest('id')->value('words'))->toBe('Something is broken. No hot water')->and(DB::table('thread_files')->count())->toBe(1)->and(($this->alerts)($this->emily))->toContain('Mia needs you now');
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}/solved");
    expect(($this->alerts)($this->mia))->toContain('Emily says it is solved');
    $this->travel(13)->hours();
    $this->artisan('stays:trips');
    expect(Report::query()->count())->toBe(0);

    $this->actingAs($this->mia)->post("/trips/{$trip->id}/problem", ['why' => 'broken', 'words' => 'Still no hot water']);
    $this->travel(13)->hours();
    $this->artisan('stays:trips');
    $this->artisan('stays:trips');
    expect(Report::query()->count())->toBe(1);
});

it('notes a guest who did not come, keeps the money by the rule, and hears the guest', function (): void {
    stripeForStays($this);
    ($this->book)($this->mia, ['pay' => true]);
    $trip = StayTrip::query()->sole();
    $this->get("/trips/{$trip->id}");
    $this->travelTo(CarbonImmutable::parse('2027-01-15 20:00', 'Australia/Sydney'));
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}/missed")->assertStatus(409);
    $this->travelTo(CarbonImmutable::parse('2027-01-16 10:00', 'Australia/Sydney'));
    $this->post("/host/guests/{$trip->id}/missed")->assertSessionHasNoErrors();
    expect($trip->refresh()->status)->toBe('missed')->and(app(Nights::class)->taken($this->stay))->toBe([])->and(($this->props)('/host/guests')['trips'][0])->toMatchArray(['kept' => 21000, 'byRule' => 0]);
    // The owner may still be kind.
    $this->post("/host/guests/{$trip->id}/back", ['dollars' => '50'])->assertSessionHasNoErrors();

    $this->actingAs($this->mia)->get("/trips/{$trip->id}")->assertOk();
    $this->post("/trips/{$trip->id}/there")->assertSessionHasNoErrors();
    expect($trip->refresh()->status)->toBe('confirmed')->and(Report::query()->count())->toBe(1)->and(app(Nights::class)->taken($this->stay))->toBe(['2027-01-16', '2027-01-17']);
    $this->actingAs($this->emily)->post("/host/guests/{$trip->id}/missed")->assertStatus(409);
});

it('lets a guest take back a booking for today that nobody answered', function (): void {
    ($this->book)($this->mia, ['arrive' => '2027-01-04', 'leave' => '2027-01-05']);
    $trip = StayTrip::query()->sole();
    $this->post("/trips/{$trip->id}/cancel")->assertSessionHasNoErrors();
    expect($trip->refresh()->status)->toBe('cancelled')->and(app(Nights::class)->taken($this->stay))->toBe([]);
});
