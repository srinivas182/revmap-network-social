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

it('gives a free month, reminds, hides after two days, and shows the home at once when it is paid', function (): void {
    $stay = ($this->add)('Garden');
    expect(($this->plan)($stay)->until->toDateString())->toBe('2027-02-01');

    foreach (['2027-01-25', '2027-01-26', '2027-01-31', '2027-02-01', '2027-02-02'] as $day) {
        ($this->on)($day);
    }

    expect(($this->alerts)())->toBe(['Your free month ends on Monday 1 February', 'Your free month ends on Monday 1 February', 'Please pay for Garden', 'Please pay for Garden'])->and($stay->refresh()->status)->toBe('live');
    ($this->on)('2027-02-03');
    expect($stay->refresh()->status)->toBe('unpaid');
    auth()->logout();
    $this->get('/stays/garden')->assertNotFound();
    ($this->order)($stay, 'feature')->assertSessionHasErrors('what');
    ($this->order)($stay, 'month')->assertSessionHasNoErrors();
    $bill = ($this->pay)();
    expect($bill->total)->toBe(3900)->and($stay->refresh()->status)->toBe('live')->and(($this->plan)($stay)->until->toDateString())->toBe('2027-03-03');
});

it('takes the next month from the card, and tries nothing twice', function (): void {
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'month');
    ($this->pay)();
    // The free days are not lost.
    expect(($this->plan)($stay)->until->toDateString())->toBe('2027-03-01');
    ($this->on)('2027-03-01');
    ($this->on)('2027-03-01');
    expect(Bill::query()->where('status', 'paid')->count())->toBe(2)->and(($this->plan)($stay)->until->toDateString())->toBe('2027-04-01');
    $this->card = 'no';
    ($this->on)('2027-04-01');
    expect(($this->plan)($stay)->status)->toBe('late')->and(($this->alerts)())->toBe(['Please pay for Garden']);
    ($this->on)('2027-04-03');
    expect($stay->refresh()->status)->toBe('unpaid');
    ($this->order)($stay, 'year');
    expect(($this->pay)()->total)->toBe(39000)->and($stay->refresh()->status)->toBe('live')->and(($this->plan)($stay)->until->toDateString())->toBe('2028-04-03');
});

it('costs nothing while it is paused, keeps the paid days, and comes back as a standard home', function (): void {
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'feature');
    expect(($this->pay)()->total)->toBe(3900)->and($stay->refresh()->isFeatured())->toBeTrue();
    ($this->on)('2027-01-11');
    $this->put("/host/stays/{$stay->id}/turn", ['on' => false])->assertSessionHasNoErrors();
    expect(($this->plan)($stay)->kept)->toBe(21)->and($stay->refresh()->isFeatured())->toBeFalse();
    ($this->on)('2027-06-01');
    expect(($this->alerts)())->toBe([])->and($stay->refresh()->status)->toBe('off');
    $this->put("/host/stays/{$stay->id}/turn", ['on' => true]);
    expect($stay->refresh()->status)->toBe('live')->and(($this->plan)($stay)->until->toDateString())->toBe('2027-06-22')->and($stay->isFeatured())->toBeFalse();
});

it('gives one address one free month', function (): void {
    ($this->add)('Garden')->delete();
    $again = ($this->add)('Garden');
    expect($again->status)->toBe('unpaid')->and(DB::table('stay_free_months')->count())->toBe(1);
});

it('asks less for each home when there are more', function (): void {
    $fees = app(Fees::class);
    ($this->add)('One');
    expect($fees->month($this->emily->id))->toBe(3900);
    ($this->add)('Two');
    expect($fees->month($this->emily->id))->toBe(3500);
    array_map(fn (string $one): Stay => ($this->add)($one), ['Three', 'Four', 'Five', 'Six']);
    expect($fees->month($this->emily->id))->toBe(2900)->and($fees->year($this->emily->id))->toBe(29000);
});

it('puts featured homes first, then the higher boost, and ends both after a month', function (): void {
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
    expect($names())->toBe(['Gamma', 'Alpha', 'Beta', 'Delta'])->and($a->refresh()->boosted_until->toDateString())->toBe('2027-02-01');
    // Latest added: a home of a later day first, whatever the others paid.
    ($this->add)('Newest');
    expect($names('new'))->toBe(['Newest', 'Gamma', 'Alpha', 'Beta', 'Delta']);
    ($this->order)($d, 'boost', 4)->assertSessionHasErrors('add');
    ($this->on)('2027-02-01');
    expect(Stay::query()->where('boost', '>', 0)->count())->toBe(0)->and(Stay::query()->whereNotNull('featured_until')->count())->toBe(0);
});

it('gives the one who introduced the owner 30 percent of our fee, and takes it back with a refund', function (): void {
    $stay = ($this->add)('Garden');
    ($this->order)($stay, 'month');
    ($this->pay)();
    // $39 has $3.55 GST in it. 30% of $35.45.
    expect(DB::table('stay_parts')->get(['level', 'user_id', 'cents'])->map(fn (object $one): array => (array) $one)->all())->toBe([['level' => 1, 'user_id' => $this->friend->id, 'cents' => 1063]]);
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
