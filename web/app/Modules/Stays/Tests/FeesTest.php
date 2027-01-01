<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Book;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Stays\Fees;
use App\Modules\Stays\Plan;
use App\Modules\Stays\Stay;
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
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'Australia/Sydney'));
    Mail::fake();
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    $this->card = 'succeeded';
    Http::fake(function ($request) {
        $with = $request->data();
        $path = str_replace('https://api.stripe.com/v1/', '', $request->url());

        return match (true) {
            $path === 'customers' => Http::response(['id' => 'cus_1']),
            $path === 'checkout/sessions' => Http::response(['id' => 'cs_'.$with['client_reference_id'], 'url' => 'https://checkout.stripe.com/c/1']),
            str_ends_with($path, '/expire') => Http::response(['status' => 'expired']),
            $path === 'payment_intents' && $this->card === 'succeeded' => Http::response(['id' => 'pi_'.$with['metadata']['bill'], 'status' => 'succeeded', 'currency' => 'aud', 'amount_received' => (int) $with['amount'], 'payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']]]),
            default => Http::response(['error' => ['code' => 'card_declined', 'message' => 'No.']], 402),
        };
    });
    app(Settings::class)->set('billing.seller-name', 'Sample Seller Pty Ltd', 'test');
    app(Settings::class)->set('billing.seller-abn', '51824753556', 'test');

    foreach (['billing.on', 'module.stays', 'stays.fee'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->top = User::factory()->create();
    $this->friend = User::factory()->create(['introduced_by' => $this->top->id]);
    $this->emily = User::factory()->create(['name' => 'Emily Stone', 'introduced_by' => $this->friend->id]);
    app(Memberships::class)->join($this->emily, Role::Host);
    $this->add = function (string $title, array $more = []): Stay {
        $stay = Stay::query()->create([...['user_id' => $this->emily->id, 'slug' => strtolower($title), 'status' => 'live', 'title' => $title, 'kind' => 'House', 'street_number' => '1', 'street' => "{$title} Street", 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'guests' => 4, 'prices' => ['1' => 200], 'site_link' => 'https://www.garden.com.au', 'live_at' => now()], ...$more]);
        app(Fees::class)->begin($stay);

        return $stay->refresh();
    };
    $this->order = fn (Stay $stay, string $what, int $add = 0) => $this->actingAs($this->emily)->post("/host/stays/{$stay->id}/pay", ['what' => $what, 'add' => $add]);
    $this->pay = function (): Bill {
        $bill = Bill::query()->where('status', 'cart')->sole();
        app(Book::class)->settle($bill->id, ['id' => "pi_{$bill->id}", 'currency' => 'aud', 'amount_received' => $bill->total, 'setup_future_usage' => 'off_session', 'payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']]]);

        return $bill->refresh();
    };
    $this->on = function (string $day): void {
        $this->travelTo(CarbonImmutable::parse("{$day} 09:00", 'Australia/Sydney'));
        $this->artisan('stays:fees')->assertSuccessful();
    };
    $this->alerts = fn (): array => DB::table('alerts')->where('user_id', $this->emily->id)->orderBy('id')->pluck('title')->all();
    $this->plan = fn (Stay $stay): Plan => Plan::query()->where('stay_id', $stay->id)->sole();
});

it('gives four free weeks, reminds, hides after two days, and shows the home at once when it is paid', function (): void {
    $stay = ($this->add)('Garden');
    expect(($this->plan)($stay)->until->toDateString())->toBe('2027-01-29');

    foreach (['2027-01-22', '2027-01-23', '2027-01-28', '2027-01-29', '2027-01-30'] as $day) {
        ($this->on)($day);
    }

    expect(($this->alerts)())->toBe(['Your free time ends on Friday 29 January', 'Your free time ends on Friday 29 January', 'Please pay for Garden', 'Please pay for Garden'])->and($stay->refresh()->status)->toBe('live');
    ($this->on)('2027-01-31');
    expect($stay->refresh()->status)->toBe('unpaid');
    auth()->logout();
    $this->get('/stays/garden')->assertNotFound();
    ($this->order)($stay, 'feature')->assertSessionHasErrors('what');
    ($this->order)($stay, 'month')->assertSessionHasNoErrors();
    $bill = ($this->pay)();
    expect($bill->total)->toBe(12000)->and($stay->refresh()->status)->toBe('live')->and(($this->plan)($stay)->until->toDateString())->toBe('2027-02-28');
});

it('takes the next four weeks from the card, and tries nothing twice', function (): void {
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'month');
    ($this->pay)();
    // The free days are not lost.
    expect(($this->plan)($stay)->until->toDateString())->toBe('2027-02-26');
    ($this->on)('2027-02-26');
    ($this->on)('2027-02-26');
    expect(Bill::query()->where('status', 'paid')->count())->toBe(2)->and(($this->plan)($stay)->until->toDateString())->toBe('2027-03-26');
    $this->card = 'no';
    ($this->on)('2027-03-26');
    expect(($this->plan)($stay)->status)->toBe('late')->and(($this->alerts)())->toBe(['Please pay for Garden']);
    ($this->on)('2027-03-28');
    expect($stay->refresh()->status)->toBe('unpaid');
    ($this->order)($stay, 'year');
    expect(($this->pay)()->total)->toBe(130000)->and($stay->refresh()->status)->toBe('live')->and(($this->plan)($stay)->until->toDateString())->toBe('2028-03-28');
});

it('costs nothing while it is paused, keeps the paid days, and comes back as a standard home', function (): void {
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'feature');
    expect(($this->pay)()->total)->toBe(8000)->and($stay->refresh()->isFeatured())->toBeTrue();
    ($this->on)('2027-01-11');
    $this->put("/host/stays/{$stay->id}/turn", ['on' => false])->assertSessionHasNoErrors();
    expect(($this->plan)($stay)->kept)->toBe(18)->and($stay->refresh()->isFeatured())->toBeFalse();
    ($this->on)('2027-06-01');
    expect(($this->alerts)())->toBe([])->and($stay->refresh()->status)->toBe('off');
    $this->put("/host/stays/{$stay->id}/turn", ['on' => true]);
    expect($stay->refresh()->status)->toBe('live')->and(($this->plan)($stay)->until->toDateString())->toBe('2027-06-19')->and($stay->isFeatured())->toBeFalse();
});

it('gives one address one free time', function (): void {
    ($this->add)('Garden')->delete();
    $again = ($this->add)('Garden');
    expect($again->status)->toBe('unpaid')->and(DB::table('stay_free_months')->count())->toBe(1);
});

it('asks less for each home when there are more', function (): void {
    $fees = app(Fees::class);
    ($this->add)('One');
    expect($fees->month($this->emily->id))->toBe(12000)->and($fees->year($this->emily->id))->toBe(130000)->and($fees->feature($this->emily->id))->toBe(8000);
    ($this->add)('Two');
    expect($fees->month($this->emily->id))->toBe(10800);
    array_map(fn (string $one): Stay => ($this->add)($one), ['Three', 'Four', 'Five', 'Six']);
    expect($fees->month($this->emily->id))->toBe(8800)->and($fees->year($this->emily->id))->toBe(95300)->and($fees->feature($this->emily->id))->toBe(11200);
});

it('puts featured homes first, then the higher boost, and ends both after four weeks', function (): void {
    [$a, $b, $c, $d] = array_map(fn (string $one): Stay => ($this->add)($one), ['Alpha', 'Beta', 'Gamma', 'Delta']);
    ($this->order)($a, 'boost', 20);
    ($this->pay)();
    ($this->order)($b, 'boost', 50);
    ($this->pay)();
    ($this->order)($c, 'feature');
    ($this->pay)();
    $names = fn (string $sort = ''): array => array_column($this->get("/stays?sort={$sort}")->viewData('page')['props']['stays'], 'name');
    expect($names())->toBe(['Gamma', 'Beta', 'Alpha', 'Delta']);
    // More on top of a boost that runs: a higher place until the same day.
    $this->travel(5)->days();
    ($this->order)($a, 'boost', 40);
    ($this->pay)();
    expect($names())->toBe(['Gamma', 'Alpha', 'Beta', 'Delta'])->and($a->refresh()->boosted_until->toDateString())->toBe('2027-01-29');
    // Latest added: a home of a later day first, whatever the others paid.
    ($this->add)('Newest');
    expect($names('new'))->toBe(['Newest', 'Gamma', 'Alpha', 'Beta', 'Delta']);
    ($this->order)($d, 'boost', 4)->assertSessionHasErrors('add');
    ($this->on)('2027-01-29');
    expect(Stay::query()->where('boost', '>', 0)->count())->toBe(0)->and(Stay::query()->whereNotNull('featured_until')->count())->toBe(0);
});

it('gives the one who introduced the owner 30 percent of our fee, and takes it back with a refund', function (): void {
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'month');
    ($this->pay)();
    // $120 has $10.91 GST in it. 30% of $109.09.
    expect(DB::table('stay_parts')->get(['level', 'user_id', 'cents'])->map(fn (object $one): array => (array) $one)->all())->toBe([['level' => 1, 'user_id' => $this->friend->id, 'cents' => 3272]]);
    app(Settings::class)->set('stays.share-levels', '30,5', 'test');
    ($this->order)($stay, 'boost', 110);
    ($this->pay)();
    expect(DB::table('stay_parts')->orderBy('id')->pluck('cents', 'user_id')->all())->toBe([$this->friend->id => 3000, $this->top->id => 500]);
});

it('asks nobody while paying is off', function (): void {
    app(Features::class)->change('stays.fee', Audience::Off, 'test');
    $stay = ($this->add)('Garden');
    ($this->on)('2027-06-01');
    expect($stay->refresh()->status)->toBe('live')->and(($this->alerts)())->toBe([]);
    ($this->order)($stay, 'month')->assertSessionHasErrors('what');
    // When it opens, everybody gets a week to read about it.
    app(Features::class)->change('stays.fee', Audience::Everyone, 'test');
    ($this->on)('2027-06-02');
    expect($stay->refresh()->status)->toBe('live')->and(($this->alerts)())->toBe(['Your free time ends in a week']);
});

it('lets HQ set the prices, and tells who pays by card before it goes up', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'month');
    ($this->pay)();
    $prices = ['one' => 30, 'two' => 27, 'six' => 22, 'featured' => 50, 'weeks' => 4, 'free' => 4, 'months' => 10, 'hide' => 2];
    $this->actingAs($this->emily)->get('/admin/stays/prices')->assertNotFound();
    $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => ['listings']]))->get('/admin/stays/prices')->assertForbidden();
    $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => ['money']]))->get('/admin/stays/prices')->assertInertia(fn ($page) => $page->component('stays/prices')->where('prices', $prices)->where('usual', $prices)->where('numbers.paying', 1));
    $save = fn (array $with) => $this->put('/admin/stays/prices', [...$prices, ...$with]);
    $save(['one' => 20, 'two' => 27])->assertSessionHasErrors('two');
    $save(['featured' => 30])->assertSessionHasErrors('featured');
    $save(['one' => ''])->assertSessionHasErrors('one');
    // Down, or longer times at the same price a week: nobody has to read anything.
    $save(['one' => 28, 'weeks' => 2])->assertSessionHasNoErrors();
    expect(($this->alerts)())->toBe([])->and(app(Fees::class)->month($this->emily->id))->toBe(5600);
    $save(['one' => 35, 'weeks' => 2])->assertSessionHasNoErrors();
    expect(($this->alerts)())->toBe(['The price of your stays changes']);
    // The next payment has the new price, and lasts as long as HQ says.
    ($this->on)('2027-02-26');
    expect(Bill::query()->latest('id')->first()?->total)->toBe(7000)->and(($this->plan)($stay)->until->toDateString())->toBe('2027-03-12');
});
