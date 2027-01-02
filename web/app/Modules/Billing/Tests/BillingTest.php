<?php

declare(strict_types=1);

namespace App\Modules\Billing\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\BillingSamples;
use App\Modules\Billing\Campaign;
use App\Modules\Billing\Checkout;
use App\Modules\Billing\Contracts\HomeBills;
use App\Modules\Billing\Contracts\PackagePrices;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Billing\Coupon;
use App\Modules\Billing\FeePart;
use App\Modules\Billing\FeePlan;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Money;
use App\Modules\Billing\Payer;
use App\Modules\Billing\Post;
use App\Modules\Billing\PriceTable;
use App\Modules\Billing\Product;
use App\Modules\Billing\Refunds;
use App\Modules\Billing\Rule;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\NewFromOld;
use App\Modules\Listings\Status;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Search\Contracts\SearchEngine;
use App\Modules\Search\Filters;
use App\Modules\Search\Indexer;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/** Stands in for Stripe. It remembers what was asked, and says yes or no as told. */
final class FakeStripe
{
    /** @var list<array{path: string, with: array<string, mixed>, once: string}> */
    public array $asked = [];

    public string $charge = 'succeeded';

    public string $session = 'paid';

    /** @var (Closure(array<string, mixed>): ?string)|null why it says no to a payment page */
    public ?Closure $refuses = null;

    /** @var array<string, array<string, mixed>> */
    public array $payments = [];

    public function __invoke(Request $request): PromiseInterface
    {
        $path = Str::before(Str::after($request->url(), '/v1/'), '?');
        $with = $request->method() === 'POST' ? $request->data() : [];
        $request->method() === 'POST' && $this->asked[] = ['path' => $path, 'with' => $with, 'once' => $request->header('Idempotency-Key')[0] ?? ''];
        $card = ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']];

        return match (true) {
            // Stripe took this field away on 30 September 2026. The real one says no as well.
            array_key_exists('payment_method_types', $with) => Http::response(['error' => ['message' => 'The `payment_method_types` parameter is no longer supported.', 'code' => 'payment_method_types_no_longer_supported']], 400),
            $path === 'checkout/sessions' && ($why = $this->refuses === null ? null : ($this->refuses)($with)) !== null => Http::response(['error' => ['message' => $why, 'code' => 'parameter_invalid']], 400),
            $path === 'customers' => Http::response(['id' => 'cus_1']),
            $path === 'checkout/sessions' => Http::response(['id' => 'cs_'.$with['client_reference_id'], 'url' => 'https://checkout.stripe.com/c/'.$with['client_reference_id']]),
            str_ends_with($path, '/expire') => Http::response(['status' => $this->session === 'paid' ? 'complete' : 'expired'], $this->session === 'paid' ? 400 : 200),
            str_starts_with($path, 'checkout/sessions/') => Http::response(['status' => 'complete', 'payment_intent' => 'pi_page_'.Str::after($path, 'cs_')]),
            str_starts_with($path, 'payment_intents/') => Http::response($this->payments[Str::after($path, '/')] ?? []),
            $path === 'payment_intents' && $this->charge !== 'succeeded' && $this->charge !== 'processing' => Http::response(['error' => ['message' => 'Declined', 'decline_code' => $this->charge]], 402),
            $path === 'payment_intents' => Http::response(['id' => 'pi_auto_'.$with['metadata']['bill'].'_'.$with['metadata']['try'], 'status' => $this->charge, 'amount_received' => (int) $with['amount'], 'currency' => 'aud', 'payment_method' => $card, 'metadata' => $with['metadata']]),
            $path === 'refunds' => Http::response(['id' => 're_'.count($this->asked), 'status' => 'succeeded']),
            default => Http::response([]),
        };
    }

    public function pay(Bill $bill, ?string $id = null, string $status = 'succeeded'): string
    {
        $id ??= "pi_page_{$bill->id}";
        $this->payments[$id] = ['id' => $id, 'status' => $status, 'amount_received' => $bill->total, 'currency' => 'aud', 'setup_future_usage' => 'off_session', 'metadata' => ['bill' => (string) $bill->id], 'payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']]];

        return $id;
    }

    /** @return list<array{path: string, with: array<string, mixed>, once: string}> */
    public function to(string $path): array
    {
        return array_values(array_filter($this->asked, fn (array $one): bool => $one['path'] === $path));
    }
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Storage::fake('local');
    Storage::fake('media');
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    $this->stripe = new FakeStripe;
    Http::fake($this->stripe->__invoke(...));
    app(Settings::class)->set('billing.seller-name', 'Sample Seller Pty Ltd', 'test');
    app(Settings::class)->set('billing.seller-abn', '51824753556', 'test');

    foreach (['billing.on', 'billing.packages'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->admin = staff();
    $this->owner = User::factory()->create(['name' => 'Olivia Owner', 'email' => 'olivia@example.test']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    $member = app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->owner->forceFill(['last_role' => (string) $member->id])->save();
    $this->sell = function (string $campaign, string $table = "500000\t800\n1000000\t1200", array $rule = []): Product {
        $product = Product::query()->create(['kind' => Kind::Listing, 'name' => Campaign::from($campaign)->label(), 'is_on' => true, 'rule' => (new Rule(Campaign::from($campaign), $rule['first'] ?? 50, $rule['days'] ?? 20, $rule['kinds'] ?? [], $rule['credits'] ?? 0, null, $rule['endsFree'] ?? false))->toArray()]);
        $product->prices()->create(['starts_on' => '2027-01-01', 'rows' => PriceTable::read($table, $product)]);

        return $product;
    };
    $this->home = fn (array $with = []): Listing => tap(Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'external_id' => fake()->unique()->numerify('E####'), 'crm_status' => 'active', 'kind' => 'residential', 'category' => 'House', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000, 'beds' => 3, 'baths' => 2, 'headline' => 'Light and space', 'description' => 'A sunny home near the park with three bedrooms, two bathrooms, a new kitchen, a garden, a shed and a garage for one car.', ...$with]), fn (Listing $one) => $one->media()->create(['kind' => 'photo', 'source_key' => 'a']));
    $this->buy = function (Listing|array $homes, string $campaign, array $with = []): Bill {
        $this->actingAs($this->owner)->post('/publish', ['homes' => array_map(fn (Listing $one): int => $one->id, is_array($homes) ? $homes : [$homes]), 'campaign' => $campaign, ...$with], ['X-Inertia' => 'true'])->assertStatus(409);

        return Bill::query()->latest('id')->first();
    };
    $this->news = function (string $type, array $about, string $id = ''): TestResponse {
        $body = (string) json_encode(['id' => $id ?: 'evt_'.Str::random(12), 'type' => $type, 'data' => ['object' => $about]]);
        $time = now()->getTimestamp();

        return $this->call('POST', '/stripe/news', server: ['HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", 'whsec_1'), 'CONTENT_TYPE' => 'application/json'], content: $body);
    };
    $this->paid = function (Bill $bill): Bill {
        $id = $this->stripe->pay($bill);
        ($this->news)('checkout.session.completed', ['object' => 'checkout.session', 'id' => "cs_{$bill->id}", 'payment_intent' => $id, 'metadata' => ['bill' => (string) $bill->id]])->assertOk();

        return $bill->refresh();
    };
    $this->on = fn (string $day) => tap($this->travelTo(CarbonImmutable::parse("{$day} 09:00", 'Australia/Melbourne')), fn () => $this->artisan('billing:run'));
    $this->move = fn (Listing $home, Status $to) => app(Listings::class)->save($home->refresh(), ['status' => $to], null);
});

it('holds a CRM home as a draft, keeps it fresh, and publishes it when the package is paid', function (): void {
    ($this->sell)('extended_sale', rule: ['credits' => 5]);
    $send = fn (string $price, string $time, string $status = 'active') => app(ListingIntake::class)->receive(new IncomingListing($this->agency->id, 'E1', CarbonImmutable::parse($time), md5($time), ['kind' => 'residential', 'category' => 'House', 'status' => $status, 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => (int) $price, 'beds' => 3, 'baths' => 2, 'headline' => 'Light and space', 'description' => 'A sunny home near the park with three bedrooms, two bathrooms, a new kitchen, a garden, a shed and a garage for one car.'], [['kind' => 'photo', 'url' => 'https://93.184.216.34/1.jpg', 'version' => '1']], source: 'feed:1'));
    $send('480000', '2027-01-20 08:00');
    DB::table('listing_media')->update(['status' => 'ready']);
    $home = Listing::query()->sole();
    expect($home->status)->toBe(Status::Draft)->and($home->published_at)->toBeNull();
    $send('490000', '2027-01-20 09:00', 'under_offer');
    expect($home->refresh()->price)->toBe(490000)->and($home->status)->toBe(Status::Draft);

    $this->actingAs($this->owner)->get('/listings')->assertInertia(fn ($page) => $page->where('forPackage', 1));
    $this->get('/publish')->assertInertia(fn ($page) => $page->where('homes.0.fees.extended_sale.now', 40000)->where('homes.0.fees.extended_sale.full', 80000)->where('homes.0.ready', true));
    $bill = ($this->buy)($home, 'extended_sale');
    expect($bill->status)->toBe('cart')->and($bill->number)->toBeNull()->and($home->refresh()->status)->toBe(Status::Draft)
        ->and($this->stripe->to('checkout/sessions')[0]['with'])->toMatchArray(['mode' => 'payment', 'customer' => 'cus_1', 'allowed_payment_method_types' => ['card']])
        ->and($this->stripe->to('checkout/sessions')[0]['with']['payment_method_options']['card']['setup_future_usage'])->toBe('off_session');

    $bill = ($this->paid)($bill);
    expect($bill->only(['status', 'number', 'total', 'gst']))->toBe(['status' => 'paid', 'number' => 'SRE-00001', 'total' => 40000, 'gst' => 3636])
        // What the CRM last said.
        ->and($home->refresh()->status)->toBe(Status::UnderOffer)->and($home->published_at)->not->toBeNull()
        ->and($bill->payer->method['label'])->toBe('Visa ending 4242')->and(DB::table('ai_purses')->value('extra'))->toBe(5);
    $send('495000', '2027-01-20 10:00');
    expect($home->refresh()->status)->toBe(Status::Active)->and($home->price)->toBe(495000);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('olivia@example.test') && $mail->letter->subject === 'Paid: $400');
});

it('leaves homes alone while packages are off, and while SRE cannot take money', function (): void {
    ($this->sell)('extended_sale');
    app(Features::class)->change('billing.packages', Audience::Off, 'test');
    $draft = ($this->home)();
    expect(app(Listings::class)->needsPackage($draft))->toBeFalse();
    app(Features::class)->change('billing.packages', Audience::Everyone, 'test');
    expect(app(Listings::class)->needsPackage($draft))->toBeTrue()->and(app(Listings::class)->needsPackage(($this->home)(['status' => 'active'])))->toBeFalse()->and(app(Listings::class)->needsPackage(($this->home)(['is_rental' => true])))->toBeTrue();
    app(Settings::class)->set('billing.seller-abn', null, 'test');
    expect(app(Listings::class)->needsPackage($draft))->toBeFalse();
});

it('charges the rest of an Extended Sale after 30 days, or when it is sold', function (): void {
    ($this->sell)('extended_sale');
    [$slow, $fast] = [($this->home)(), ($this->home)(['price' => 900000])];
    ($this->paid)(($this->buy)([$slow, $fast], 'extended_sale'));
    expect(Bill::query()->sole()->total)->toBe(100000);
    ($this->on)('2027-01-25');
    ($this->move)($fast, Status::Sold);
    $this->artisan('billing:run');
    $rest = Bill::query()->latest('id')->first();
    expect($rest->only(['status', 'total', 'number']))->toBe(['status' => 'paid', 'total' => 60000, 'number' => 'SRE-00002']);
    ($this->on)('2027-02-18');
    expect(Bill::query()->count())->toBe(2);
    ($this->on)('2027-02-19');
    expect(Bill::query()->count())->toBe(3)->and(Bill::query()->latest('id')->first()->total)->toBe(40000);
    ($this->move)($slow, Status::Sold);
    $this->artisan('billing:run');
    expect(Bill::query()->count())->toBe(3)->and((int) Bill::query()->sum('total'))->toBe(200000);
});

it('charges by the day as before, with one invoice a month', function (): void {
    // 0.1% listing fee and 0.06% marketing bonus of the home's own price: $768.
    ($this->sell)('accelerated', "500000\t0.1\t0.06");
    $home = ($this->home)();
    ($this->paid)(($this->buy)($home, 'accelerated'));
    $each = Campaign::days(38400, 20);
    expect(array_sum($each))->toBe(38400)->and($each[0])->toBe(3700)->and($each[1])->toBe(3500);
    ($this->on)('2027-02-01');
    expect(Bill::query()->latest('id')->first()->total)->toBe(array_sum(array_slice($each, 0, 12)));
    ($this->on)('2027-02-03');
    ($this->move)($home, Status::Sold);
    $this->artisan('billing:run');
    // 1, 2 and 3 February, and not a day more.
    expect(Bill::query()->latest('id')->first()->total)->toBe(array_sum(array_slice($each, 12, 3)));
    ($this->on)('2027-03-10');
    expect(Bill::query()->count())->toBe(3);
});

it('asks for the rest when a home by the day is taken off the market', function (): void {
    ($this->sell)('phased_release');
    $home = ($this->home)();
    ($this->paid)(($this->buy)($home, 'phased_release'));
    expect($home->refresh()->status)->toBe(Status::EarlyAccess);
    $this->actingAs($this->owner)->post("/listings/{$home->id}/status", ['status' => 'coming_soon'])->assertSessionHasNoErrors();
    $this->post("/listings/{$home->id}/status", ['status' => 'withdrawn'])->assertStatus(409);
    ($this->on)('2027-01-23');
    ($this->move)($home, Status::Withdrawn);
    $this->artisan('billing:run');
    expect((int) Bill::query()->sum('total'))->toBe(80000);
    ($this->move)($home, Status::Active);
    ($this->on)('2027-03-23');
    expect((int) Bill::query()->sum('total'))->toBe(80000);
});

it('ends free when the package says so, and cannot be used to pay nothing', function (): void {
    ($this->sell)('extended_sale', rule: ['endsFree' => true]);
    [$back, $sold, $gone] = [($this->home)(), ($this->home)(), ($this->home)()];
    ($this->paid)(($this->buy)([$back, $sold, $gone], 'extended_sale'));
    // Due on 19 February. On the 18th, one day is left.
    ($this->on)('2027-02-18');
    foreach ([$back, $sold, $gone] as $home) {
        ($this->move)($home, Status::Withdrawn);
    }
    ($this->on)('2027-04-01');
    expect(Bill::query()->count())->toBe(1);
    ($this->move)($back, Status::Active);
    ($this->move)($sold, Status::Sold);
    $this->artisan('billing:run');
    expect(Bill::query()->latest('id')->first()->total)->toBe(40000)->and(Bill::query()->count())->toBe(2);
    ($this->on)('2027-04-02');
    expect(Bill::query()->count())->toBe(3)->and((int) Bill::query()->sum('total'))->toBe(200000);
});

it('goes on by the day where it stopped', function (): void {
    ($this->sell)('accelerated', rule: ['endsFree' => true]);
    $home = ($this->home)();
    ($this->paid)(($this->buy)($home, 'accelerated'));
    $each = Campaign::days(40000, 20);
    ($this->on)('2027-01-22');
    ($this->move)($home, Status::Withdrawn);
    $this->artisan('billing:run');
    expect(Bill::query()->latest('id')->first()->total)->toBe(array_sum(array_slice($each, 0, 3)));
    ($this->on)('2027-03-01');
    ($this->move)($home, Status::Active);
    ($this->on)('2027-04-01');
    expect((int) Bill::query()->sum('total'))->toBe(80000)->and(Bill::query()->latest('id')->first()->total)->toBe(array_sum(array_slice($each, 3)));
});

it('asks for the difference when the price goes up, and once only', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)();
    ($this->paid)(($this->buy)($home, 'extended_sale'));
    foreach ([450000, 700000, 600000, 900000] as $price) {
        app(Listings::class)->save($home->refresh(), ['price' => $price], null);
    }
    $this->artisan('billing:run');
    expect(Bill::query()->latest('id')->first()->total)->toBe(40000)->and(Bill::query()->count())->toBe(2);
    // The payer reads why, as nobody at SRE sets the price of the home.
    $letter = null;
    $post = $this->mock(Messenger::class);
    $post->shouldReceive('canEmail')->andReturn(true);
    $post->shouldReceive('email')->andReturnUsing(function (string $to, Letter $one) use (&$letter): void {
        $letter = $one;
    });
    app(Post::class)->ask(Bill::query()->latest('id')->first());
    expect(implode(' ', $letter->lines))->toContain('the difference, because the price is now $700,000')->toContain('SRE does not set that price');
});

it('asks the whole fee of a rental at the start, also when the package said half, and then only the difference for a higher rent', function (string $how): void {
    ($this->sell)('extended_rent', "500\t150\n1000\t250", ['first' => 50]);
    $home = ($this->home)(['is_rental' => true, 'rent_week' => 500, 'price' => null]);
    expect(($this->paid)(($this->buy)($home, 'extended_rent'))->total)->toBe(15000);
    // A higher rent: the whole difference, at once and on an invoice of its own.
    app(Listings::class)->save($home->refresh(), ['rent_week' => 1000], null);
    $more = Bill::query()->with('lines')->latest('id')->first();
    expect($more->total)->toBe(10000)->and($more->lines->sole()->words)->toContain('the difference, because the rent is now $1,000: $250 less $150');
    ($this->move)($home, Status::from($how));
    ($this->on)('2027-06-01');
    expect(Bill::query()->count())->toBe(2)->and((int) Bill::query()->sum('total'))->toBe(25000);
})->with(['let', 'withdrawn']);

it('rents a home out again only as a new listing with a new package', function (): void {
    ($this->sell)('extended_rent', "1000\t195", ['first' => 100]);
    $home = ($this->home)(['is_rental' => true, 'rent_week' => 650, 'price' => null]);
    ($this->paid)(($this->buy)($home, 'extended_rent'));
    ($this->move)($home, Status::Let);
    expect(Status::Let->next(true))->toBe([])->and(fn () => app(Listings::class)->move($home->refresh(), Status::Active, null))->toThrow(ValidationException::class)
        ->and(fn () => app(Listings::class)->move($home->refresh(), Status::Draft, null))->toThrow(ValidationException::class);
    $new = app(NewFromOld::class)->make($home->refresh(), $this->owner);
    expect($new->package)->toBeNull()->and($new->status)->toBe(Status::Draft)->and(app(Listings::class)->needsPackage($new))->toBeTrue()->and($home->refresh()->status)->toBe(Status::Let);
});

it('shows the agency only the home that the agent asked for', function (): void {
    ($this->sell)('extended_sale');
    ($this->sell)('accelerated');
    [$home, $other] = [($this->home)(['status' => 'draft']), ($this->home)(['status' => 'draft', 'street_number' => '77'])];
    $this->actingAs($this->owner)->get("/publish?homes={$home->id}")->assertInertia(fn ($page) => $page->has('homes', 2)->where('asked', null));
    $this->get("/publish?homes={$home->id}&asked=accelerated")->assertInertia(fn ($page) => $page->has('homes', 1)->where('homes.0.id', $home->id)->where('asked.campaign', 'accelerated')->where('maySeller', false));
    $this->get("/publish?homes={$home->id}&asked=any")->assertInertia(fn ($page) => $page->has('homes', 1)->where('asked.campaign', null));
});

it('opens a window after paying, with the listing and the invoice', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)();
    $bill = ($this->paid)(($this->buy)($home, 'extended_sale'));
    $this->actingAs($this->owner)->get("/billing/{$bill->id}/done")->assertRedirect('/listings')->assertSessionHas('live', fn (array $live): bool => $live['title'] === 'Your listing is live' && $live['link'] === "/property/{$home->id}");
});

it('shows on the page of a home the invoices that this person may read, and no others', function (): void {
    ($this->sell)('extended_sale');
    $mia = User::factory()->create();
    $leo = User::factory()->create();
    foreach ([$mia, $leo] as $agent) {
        $agent->forceFill(['last_role' => (string) app(People::class)->add($agent, Role::Agent, $this->agency, 'active', ['listings'])->id])->save();
    }
    $home = ($this->home)(['agent_id' => $mia->id]);
    $bill = ($this->paid)(($this->buy)($home, 'extended_sale'));
    ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    foreach ([$this->owner, $mia] as $person) {
        $this->actingAs($person->refresh())->get("/listings/{$home->id}")->assertOk()->assertInertia(fn ($page) => $page->has('bills', 1)->where('bills.0.id', $bill->id)->where('bills.0.status', 'paid'));
    }
    expect(app(HomeBills::class)->of($leo, $home->id))->toBe([]);

    // What the agency paid to raise the bonus of this home is there too, and for nobody else. An advert of the agency is not.
    $more = fn (string $kind, string $number): Bill => tap(Bill::query()->create(['payer_id' => $bill->payer_id, 'user_id' => $this->owner->id, 'agency_id' => $this->agency->id, 'kind' => $kind, 'status' => 'paid', 'total' => 9000, 'gst' => 818, 'number' => $number, 'issued_on' => today(), 'due_on' => today(), 'paid_at' => now(), 'seller' => [], 'buyer' => []]), fn (Bill $one) => $one->lines()->create(['subject_id' => $home->id, 'words' => 'SNB raise', 'amount' => 9000]));
    [$boost, $advert] = [$more('boost', 'SRE-B1'), $more('advert', 'SRE-A1')];
    $this->actingAs($mia)->get("/listings/{$home->id}")->assertInertia(fn ($page) => $page->has('bills', 2)->where('bills.0.id', $boost->id));
    $this->get("/billing/{$boost->id}")->assertOk();
    $this->get("/billing/{$advert->id}")->assertNotFound();
    $this->actingAs($leo)->get("/billing/{$boost->id}")->assertNotFound();
});

it('comes back to the invoice when a home was live before, and to the listings when it goes live now', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)();
    ($this->paid)(($this->buy)($home, 'extended_sale'));
    $payer = Payer::query()->where('agency_id', $this->agency->id)->sole();
    $rest = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'kind' => 'listing', 'status' => 'paid', 'total' => 5030, 'gst' => 457, 'number' => 'SRE-X9', 'issued_on' => today(), 'due_on' => today(), 'paid_at' => now(), 'seller' => [], 'buyer' => []]);
    $rest->lines()->create(['subject_id' => $home->id, 'words' => 'The difference', 'amount' => 5030]);
    $this->actingAs($this->owner)->get("/billing/{$rest->id}/done")->assertRedirect("/billing/{$rest->id}")->assertSessionMissing('live');
});

it('tells an owner who looks as a member where the invoices of the agency are', function (): void {
    $agency = $this->owner->last_role;
    $this->actingAs($this->owner)->get('/billing')->assertInertia(fn ($page) => $page->where('agencyRole', null));
    $member = app(People::class)->add($this->owner, Role::Buyer, null, 'active');
    $this->owner->forceFill(['last_role' => (string) $member->id])->save();
    $this->actingAs($this->owner->refresh())->get('/billing')->assertInertia(fn ($page) => $page->where('agencyRole', ['id' => $agency, 'name' => 'Bay Realty']));
});

it('sells a Basic package once, and the home stands under all others in every order, with a small card', function (): void {
    foreach (['search.site', 'site.public', 'boosts.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    // 60% less than the normal package, whatever that costs.
    ($this->sell)('basic', '1000000 200')->prices()->update(['rows' => json_encode([['less' => 60]])]);
    ($this->sell)('extended_sale');
    [$low, $high, $basic, $cheap] = array_map(fn (int $price): Listing => ($this->home)(['price' => $price]), [500000, 900000, 700000, 100000]);
    ($this->paid)(($this->buy)([$low, $high], 'extended_sale'));
    $this->travel(1)->days();
    $bill = ($this->paid)(($this->buy)([$basic, $cheap], 'basic'));
    // All of it now, and nothing later.
    expect($bill->total)->toBe(48000 + 32000)->and(FeePart::query()->whereNull('bill_id')->where('status', 'waiting')->whereHas('plan', fn ($plan) => $plan->whereIn('listing_id', [$basic->id, $cheap->id]))->count())->toBe(0);

    foreach ([$low, $high, $basic, $cheap] as $home) {
        app(Indexer::class)->refresh($home->id);
    }

    $ids = fn (array $with): array => array_column(app(SearchEngine::class)->page(Filters::from(['market' => 'buy', ...$with]))['homes'], 'id');
    expect($ids(['sort' => 'low']))->toBe([$low->id, $high->id, $cheap->id, $basic->id])
        ->and($ids(['sort' => 'high']))->toBe([$high->id, $low->id, $basic->id, $cheap->id])
        ->and(array_slice($ids([]), 2))->toEqualCanonicalizing([$basic->id, $cheap->id])
        ->and(app(SearchEngine::class)->place($cheap->id, [], 5)['place'])->toBeGreaterThan(2)->and(app(SearchEngine::class)->place($low->id, [], 5)['place'])->toBeLessThan(3);
    $cards = collect(app(SearchEngine::class)->page(Filters::from(['market' => 'buy']))['homes'])->keyBy('id');
    expect($cards[$basic->id]['small'])->toBeTrue()->and($cards[$basic->id]['agent'])->toBeNull()->and($cards[$basic->id]['agency'])->toBe('')->and($cards[$low->id])->not->toHaveKey('small');
    // The owner asks a higher price: 60% less of the higher normal price, and only the difference.
    app(Listings::class)->save($cheap->refresh(), ['price' => 900000], null);
    expect(FeePart::query()->latest('id')->first()->amount)->toBe(48000 - 32000);
    $this->actingAs($this->owner)->get("/boosts?home={$basic->id}")->assertInertia(fn ($page) => $page->where('raise.basic', true)->where('raise.share', null));
    $this->post('/boosts', ['home' => $basic->id, 'raise' => 50])->assertSessionHasErrors(['raise' => 'This home has the Basic package. It goes up to a normal package first.']);
});

it('goes up from Basic for the difference, and then it is a normal home', function (): void {
    foreach (['search.site', 'site.public', 'boosts.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    ($this->sell)('basic')->prices()->update(['rows' => json_encode([['less' => 60]])]);
    $normal = ($this->sell)('extended_sale', "500000\t600\n1000000\t1000");
    $home = ($this->home)(['price' => 700000]);
    $other = ($this->home)(['price' => 700000]);
    ($this->paid)(($this->buy)($home, 'basic'));
    ($this->paid)(($this->buy)($other, 'extended_sale'));
    $page = fn () => $this->actingAs($this->owner)->get("/publish/{$home->id}/upgrade");
    $page()->assertInertia(fn ($page) => $page->component('billing/upgrade')->where('full', 100000)->where('paid', 40000)->where('pay', 60000));
    $this->get("/listings/{$home->id}")->assertInertia(fn ($page) => $page->where('life.basic', true));
    $this->get("/listings/{$other->id}")->assertInertia(fn ($page) => $page->where('life.basic', false));
    $this->get("/publish/{$other->id}/upgrade")->assertRedirect("/listings/{$other->id}");
    // The price on the page is the price that is paid, and nobody upgrades the home of somebody else.
    $this->post("/publish/{$home->id}/upgrade", ['pay' => 1])->assertSessionHasErrors('order');
    $this->actingAs($this->admin)->post("/publish/{$home->id}/upgrade", ['pay' => 60000])->assertNotFound();
    $this->actingAs($this->owner)->post("/publish/{$home->id}/upgrade", ['pay' => 60000], ['X-Inertia' => 'true'])->assertStatus(409);
    $bill = Bill::query()->latest('id')->first();
    expect($bill->total)->toBe(60000)->and($bill->lines->sole()->words)->toContain('the difference, up from Basic');
    // Its page says nothing about who sells it, and two photos at most.
    DB::table('listing_media')->where('listing_id', $home->id)->delete();
    foreach (range(1, 4) as $at) {
        $home->media()->create(['kind' => 'photo', 'position' => $at, 'status' => 'ready', 'source_key' => "p{$at}", 'source' => "p{$at}"]);
    }
    $slug = app(PublicHomes::class)->page($home->id)['slug'];
    auth()->logout();
    $this->get("/property/{$slug}")->assertInertia(fn ($page) => $page->where('isBasic', true)->where('agent', null)->where('agency', null)->has('page.media', 2)->where('page.phone', null)->where('home.agency', 'Social Real Estate')->where('home.agent', null));
    $this->actingAs($this->owner);
    // Left without paying: it stays Basic.
    expect(app(PackagePrices::class)->isBasic($home->id))->toBeTrue();
    $published = $home->refresh()->published_at;
    ($this->paid)($bill);
    app(Indexer::class)->refresh($home->id);
    expect($home->refresh()->package)->toBe((string) $normal->id)->and($home->status)->toBe(Status::Active)->and($home->published_at->equalTo($published))->toBeTrue()
        ->and(app(PackagePrices::class)->isBasic($home->id))->toBeFalse()->and(app(PackagePrices::class)->full([$home->id, $other->id]))->toBe([$home->id => 100000, $other->id => 100000])
        ->and(DB::table('search_homes')->where('listing_id', $home->id)->value('basic'))->toBeFalse();
    $this->get("/property/{$slug}")->assertInertia(fn ($page) => $page->where('isBasic', false)->where('agency.name', 'Bay Realty')->has('page.media', 4));
    $this->get("/boosts?home={$home->id}")->assertInertia(fn ($page) => $page->where('raise.basic', false)->where('raise.package', 1000));
    $page()->assertRedirect("/listings/{$home->id}");
    // Nothing is asked twice: not after 30 days, and not for the same price.
    ($this->on)('2027-04-20');
    expect(Bill::query()->whereHas('lines', fn ($line) => $line->where('subject_id', $home->id))->sum('total'))->toEqual(100000);
    app(Listings::class)->save($home->refresh(), ['price' => 400000], null);
    app(Listings::class)->save($home->refresh(), ['price' => 900000], null);
    expect(FeePart::query()->whereHas('plan', fn ($plan) => $plan->where('listing_id', $home->id))->where('why', 'like', 'the difference%')->count())->toBe(0);
});

it('shows the homes of every page once, also when Basic homes begin in the middle of a page', function (int $others, int $basics): void {
    foreach (range(1, $others + $basics) as $n) {
        $home = ($this->home)(['status' => 'active', 'price' => 400000 + $n * 1000]);
        app(Indexer::class)->refresh($home->id);
        $n <= $basics && DB::table('search_homes')->where('listing_id', $home->id)->update(['basic' => true]);
    }

    $all = [];
    foreach (range(1, 4) as $page) {
        $all = [...$all, ...array_column(app(SearchEngine::class)->page(Filters::from(['market' => 'buy', 'sort' => 'low', 'page' => $page]))['homes'], 'id')];
    }
    $right = [...DB::table('search_homes')->where('basic', false)->orderBy('price')->pluck('listing_id'), ...DB::table('search_homes')->where('basic', true)->orderBy('price')->pluck('listing_id')];
    expect($all)->toBe(array_slice($right, 0, 4 * Filters::PAGE))->and(count($all))->toBe($others + $basics);
})->with([[30, 30], [24, 10], [0, 30], [50, 1]]);

it('takes a rental fee once', function (): void {
    ($this->sell)('extended_rent', '1000	195', ['first' => 100]);
    $home = ($this->home)(['is_rental' => true, 'rent_week' => 650, 'price' => null]);
    ($this->paid)(($this->buy)($home, 'extended_rent'));
    ($this->on)('2027-06-01');
    expect(Bill::query()->sole()->total)->toBe(19500)->and($home->refresh()->status)->toBe(Status::Active);
});

it('never takes money twice for one thing', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)();
    $this->stripe->session = 'open';
    $first = ($this->buy)($home, 'extended_sale');
    $second = ($this->buy)($home, 'extended_sale');
    expect($first->refresh()->status)->toBe('cancelled')->and($second->status)->toBe('cart');
    ($this->paid)($second);
    ($this->paid)($second);
    // The first page was somehow paid as well: that money goes straight back.
    ($this->paid)($first);
    expect(Bill::query()->where('status', 'paid')->count())->toBe(1)->and($this->stripe->to('refunds'))->toHaveCount(1)->and($this->stripe->to('refunds')[0]['with']['payment_intent'])->toBe("pi_page_{$first->id}")->and(FeePlan::query()->count())->toBe(1);
    $this->actingAs($this->owner)->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale'])->assertSessionHasErrors('order');
    // The same piece of news twice.
    ($this->news)('charge.dispute.created', ['payment_intent' => "pi_page_{$second->id}"], 'evt_same');
    $second->refresh()->update(['problem' => null]);
    ($this->news)('charge.dispute.created', ['payment_intent' => "pi_page_{$second->id}"], 'evt_same');
    expect($second->refresh()->problem)->toBeNull();
});

it('believes only Stripe', function (): void {
    ($this->sell)('extended_sale');
    $bill = ($this->buy)(($this->home)(), 'extended_sale');
    $this->stripe->pay($bill);
    $body = (string) json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['object' => 'checkout.session', 'payment_intent' => "pi_page_{$bill->id}", 'metadata' => ['bill' => $bill->id]]]]);
    foreach (['', 't='.now()->getTimestamp().',v1='.str_repeat('a', 64), 't='.($old = now()->subMinutes(6)->getTimestamp()).',v1='.hash_hmac('sha256', "{$old}.{$body}", 'whsec_1')] as $mark) {
        $this->call('POST', '/stripe/news', server: ['HTTP_STRIPE_SIGNATURE' => $mark], content: $body)->assertStatus(400);
    }
    // A real payment that is for something else, or for less.
    $this->stripe->payments['pi_other'] = [...$this->stripe->payments["pi_page_{$bill->id}"], 'id' => 'pi_other', 'metadata' => ['bill' => '999']];
    ($this->news)('checkout.session.completed', ['object' => 'checkout.session', 'payment_intent' => 'pi_other', 'metadata' => ['bill' => (string) $bill->id]])->assertOk();
    $this->stripe->payments['pi_less'] = [...$this->stripe->payments["pi_page_{$bill->id}"], 'id' => 'pi_less', 'amount_received' => 100];
    ($this->news)('checkout.session.completed', ['object' => 'checkout.session', 'payment_intent' => 'pi_less', 'metadata' => ['bill' => (string) $bill->id]])->assertServerError();
    expect($bill->refresh()->status)->toBe('cart');
    $this->actingAs($this->owner)->get("/billing/{$bill->id}/done")->assertRedirect('/listings');
    expect($bill->refresh()->status)->toBe('paid');
});

it('tries again when a card fails, tells them each time, and stops', function (): void {
    ($this->sell)('extended_sale');
    ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    $this->stripe->charge = 'insufficient_funds';
    ($this->on)('2027-02-19');
    $bill = Bill::query()->latest('id')->first();
    expect($bill->only(['status', 'tries']))->toBe(['status' => 'open', 'tries' => 1]);
    // Stripe also sends the news of the same failure.
    ($this->news)('payment_intent.payment_failed', ['object' => 'payment_intent', 'id' => 'pi_x', 'metadata' => ['bill' => (string) $bill->id, 'try' => '0'], 'last_payment_error' => ['decline_code' => 'insufficient_funds']]);
    expect($bill->refresh()->tries)->toBe(1);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => in_array('There was not enough money in the account.', $mail->letter->lines, true));
    foreach (['2027-02-20', '2027-02-21', '2027-02-22', '2027-02-24', '2027-02-26', '2027-02-27', '2027-03-20'] as $day) {
        ($this->on)($day);
    }
    expect($bill->refresh()->only(['status', 'tries']))->toBe(['status' => 'late', 'tries' => 5])->and(array_unique(array_column($this->stripe->to('payment_intents'), 'once')))->toHaveCount(5);

    $this->actingAs($this->owner)->post('/publish', ['homes' => [($this->home)()->id], 'campaign' => 'extended_sale'])->assertSessionHasErrors(['order' => 'An earlier invoice is overdue. Please pay it first, in Billing.']);
    $this->post("/billing/{$bill->id}/pay")->assertRedirect();
    ($this->paid)($bill->refresh());
    expect($bill->refresh()->status)->toBe('paid');
});

it('asks the same question again after no answer', function (): void {
    ($this->sell)('extended_sale');
    ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    $this->stripe->charge = 'processing';
    ($this->on)('2027-02-19');
    $bill = Bill::query()->latest('id')->first();
    expect($bill->status)->toBe('moving');
    ($this->on)('2027-02-21');
    expect($this->stripe->to('payment_intents'))->toHaveCount(1);
    $id = $this->stripe->pay($bill, "pi_auto_{$bill->id}_0");
    ($this->news)('payment_intent.succeeded', ['object' => 'payment_intent', 'id' => $id, 'metadata' => ['bill' => (string) $bill->id, 'try' => '0']]);
    expect($bill->refresh()->status)->toBe('paid');
});

it('sends an invoice when no card is saved, and says when it is late', function (): void {
    ($this->sell)('extended_sale');
    ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    $this->actingAs($this->owner)->withSession(['access.confirmed_at' => now()->getTimestamp()]);
    Payer::query()->sole()->update(['method' => null]);
    ($this->on)('2027-02-19');
    $bill = Bill::query()->latest('id')->first();
    expect($bill->status)->toBe('open')->and($bill->due_on->toDateString())->toBe('2027-02-26')->and($this->stripe->to('payment_intents'))->toBe([]);
    ($this->on)('2027-02-26');
    expect($bill->refresh()->status)->toBe('open');
    ($this->on)('2027-02-27');
    expect($bill->refresh()->status)->toBe('late');
});

it('gives money back, in part or all, never more', function (): void {
    ($this->sell)('extended_sale');
    $bill = ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    $refunds = app(Refunds::class);
    $refunds->give($bill, 10000, 'A kind gesture', $this->admin);
    expect(fn () => $refunds->give($bill, 30001, 'Too much', $this->admin))->toThrow(ValidationException::class);
    $refund = $refunds->give($bill, 30000, 'The rest', $this->admin, true);
    expect($bill->refresh()->refunded)->toBe(40000)->and($refund->refresh()->only(['number', 'status', 'gst']))->toBe(['number' => 'SRE-R00002', 'status' => 'done', 'gst' => 2727])->and(FeePart::query()->where('status', 'waiting')->count())->toBe(0);
    $this->actingAs($this->owner)->get('/billing')->assertInertia(fn ($page) => $page->has('bills.0.back', 2)->where('bills.0.back.0', ['number' => 'SRE-R00001', 'amount' => 10000]));
    ($this->news)('refund.failed', ['id' => $refund->stripe_id, 'status' => 'failed', 'failure_reason' => 'lost_or_stolen_card']);
    expect($bill->refresh()->refunded)->toBe(10000)->and(Money::months(1)[0]['total'])->toBe(30000);
});

it('takes a discount code within its limits', function (): void {
    $product = ($this->sell)('extended_sale');
    Coupon::query()->create(['code' => 'HALF', 'percent' => 50, 'most' => 1]);
    Coupon::query()->create(['code' => 'OLD', 'amount' => 5000, 'ends_on' => '2027-01-19']);
    $home = ($this->home)();
    expect(($this->buy)($home, 'extended_sale', ['code' => 'HALF'])->total)->toBe(40000);
    app(Features::class)->change('billing.codes', Audience::Everyone, 'test');
    $this->stripe->session = 'open';
    foreach (['NOPE' => 'We do not know this code.', 'old' => 'This code has ended.'] as $code => $words) {
        $this->actingAs($this->owner)->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale', 'code' => $code])->assertSessionHasErrors(['code' => $words]);
    }
    $bill = ($this->buy)($home, 'extended_sale', ['code' => ' half ']);
    expect($bill->only(['total', 'discount']))->toBe(['total' => 20000, 'discount' => 20000]);
    ($this->paid)($bill);
    $this->post('/publish', ['homes' => [($this->home)()->id], 'campaign' => 'extended_sale', 'code' => 'HALF'])->assertSessionHasErrors(['code' => 'This code has been used up.']);
    // A price rise asks for the difference of the list price only, not for the discount.
    app(Listings::class)->save($home->refresh(), ['price' => 900000], null);
    expect(FeePart::query()->where('amount', 40000)->count())->toBe(1);
    Coupon::query()->create(['code' => 'FREE', 'percent' => 100, 'product_id' => $product->id]);
    $gift = ($this->home)();
    $this->post('/publish', ['homes' => [$gift->id], 'campaign' => 'extended_sale', 'code' => 'FREE'], ['X-Inertia' => 'true'])->assertStatus(409);
    expect($gift->refresh()->status)->toBe(Status::Active)->and($this->stripe->to('checkout/sessions'))->toHaveCount(2);
});

it('keeps money pages apart', function (): void {
    ($this->sell)('extended_sale');
    $bill = ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    $agent = User::factory()->create();
    $member = app(People::class)->add($agent, Role::Agent, $this->agency, 'active', ['listings']);
    $agent->forceFill(['last_role' => (string) $member->id])->save();
    $mine = ($this->home)(['agent_id' => $agent->id]);
    // Without the right to see its money, the page holds only what this person paid alone, and names nobody else.
    $this->actingAs($agent)->get('/billing')->assertOk()->assertInertia(fn ($page) => $page->has('bills', 0)->has('next', 0)->where('payer.name', $agent->name)->where('owed', 0)->where('method', null)->where('self', true));
    $this->get("/billing/{$bill->id}")->assertNotFound();
    $this->put('/billing/details', ['name' => 'Agent alone', 'email' => 'alone@example.test', 'abn' => null])->assertSessionHasNoErrors();
    expect($bill->payer->refresh()->name)->not->toBe('Agent alone');
    $this->get('/publish')->assertInertia(fn ($page) => $page->where('mayPay', false)->has('homes', 1));
    $this->post('/publish', ['homes' => [$mine->id], 'campaign' => 'extended_sale'])->assertForbidden();
    $other = User::factory()->create();
    $their = Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => $other->id]);
    $other->forceFill(['last_role' => (string) app(People::class)->add($other, Role::Agency, $their, 'active')->id])->save();
    foreach (['', '/pdf', '/done'] as $end) {
        $this->actingAs($other)->get("/billing/{$bill->id}{$end}")->assertNotFound();
    }
    $this->post('/publish', ['homes' => [$mine->id], 'campaign' => 'extended_sale'])->assertSessionHasErrors('order');
    $this->get('/admin/money')->assertNotFound();

    $this->actingAs($this->owner)->get('/billing')->assertInertia(fn ($page) => $page->where('next.0.amount', 40000)->where('bills.0.number', 'SRE-00001'));
    $pdf = $this->get("/billing/{$bill->id}/pdf")->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
    $this->actingAs($this->admin)->get('/admin/money')->assertInertia(fn ($page) => $page->where('coming', 40000)->where('bills.0.payer', 'Bay Realty'));
    expect($this->get('/admin/money/download?from=2027-01-01&to=2027-01-31')->streamedContent())->toContain('SRE-00001');
});

it('sells credits to the purse of the agency', function (): void {
    app(Features::class)->change('assistant.tools', Audience::Everyone, 'test');
    $pack = Product::query()->create(['kind' => Kind::Credits, 'name' => '200 AI credits', 'is_on' => true, 'rule' => (new Rule(credits: 200))->toArray()]);
    $pack->prices()->create(['starts_on' => '2027-01-01', 'rows' => [['amount' => 4900]]]);
    $this->actingAs($this->owner)->get('/ai-credits')->assertInertia(fn ($page) => $page->where('packs.0.credits', 200)->where('packs.0.price', 4900));
    $this->post('/ai-credits/buy', ['pack' => $pack->id], ['X-Inertia' => 'true'])->assertStatus(409);
    ($this->paid)(Bill::query()->sole());
    expect(DB::table('ai_purses')->where('agency_id', $this->agency->id)->value('extra'))->toBe(200);
});

it('lets Admin start, price and switch on a package, and plan a new price', function (): void {
    $this->actingAs($this->admin)->withSession(['confirmed' => 1]);
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->post('/admin/packages/starter')->assertSessionHasNoErrors();
    $product = Product::query()->where('name', 'Extended Sale')->sole();
    expect(Product::query()->where('is_on', true)->count())->toBe(0)->and($product->rules()->endsFree)->toBeFalse()->and(Product::query()->where('name', 'Accelerated')->sole()->rules()->endsFree)->toBeFalse();
    $this->put("/admin/packages/{$product->id}/switch", ['on' => true])->assertSessionHasErrors('on');
    $this->post("/admin/packages/{$product->id}/prices", ['starts_on' => '2027-01-20', 'table' => "Price up to\tFee\n$350,000\t$650\n300000 600"])->assertSessionHasNoErrors();
    $this->post("/admin/packages/{$product->id}/prices", ['starts_on' => '2027-02-01', 'table' => '300000 700'])->assertSessionHasNoErrors();
    $this->post("/admin/packages/{$product->id}/prices", ['starts_on' => '2027-01-19', 'table' => '300000 1'])->assertSessionHasErrors('starts_on');
    $this->put("/admin/packages/{$product->id}/switch", ['on' => true])->assertSessionHasNoErrors();
    $till = app(Till::class);
    expect([$till->price($product->id, 300000), $till->price($product->id, 300001), $till->price($product->id, 9_000_000)])->toBe([60000, 65000, 65000]);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:01', 'Australia/Melbourne'));
    expect($till->price($product->id, 300000))->toBe(70000);
});

it('reads a price table as people paste it, and says which line is wrong', function (string $kind, string $table, array|string $want): void {
    $read = fn (): array => PriceTable::read($table, new Product(['kind' => $kind]));
    is_array($want) ? expect($read())->toBe($want) : expect($read)->toThrow(ValidationException::class, $want);
})->with([
    ['listing', "300,000\t$600\n\n350,000\t$650.50", [['upto' => 300000, 'amount' => 60000], ['upto' => 350000, 'amount' => 65050]]],
    ['listing', '500000  0.12%  0.08%', [['upto' => 500000, 'list' => 0.12, 'social' => 0.08]]],
    ['listing', "300000\t600\n300000\t700", 'The same amount is there twice.'],
    ['listing', "300000\t600\n350000\tabout 700", 'Line 2: Use numbers only.'],
    ['listing', "300000\t0.5", 'Line 1: A price is 0, or from $1 to $100,000.'],
    ['credits', '49', [['amount' => 4900]]],
    ['advert', "90\n3220\t120", [['amount' => 9000], ['postcode' => '3220', 'amount' => 12000]]],
]);

it('shows every price to anyone, once the site is open', function (): void {
    ($this->sell)('extended_sale');
    ($this->sell)('extended_rent', "1000\t195", ['first' => 100]);
    $this->get('/prices')->assertNotFound();
    app(Features::class)->change('site.public', Audience::Everyone, 'test');
    $this->get('/prices?price=480,000')->assertInertia(fn ($page) => $page->component('site/prices')->where('packages.0.full', 80000)->where('packages.0.now', 40000)->where('packages.1.full', 19500)->where('packages.1.rental', true));
    $this->get('/prices?price=abc&postcode=<x>')->assertOk()->assertInertia(fn ($page) => $page->where('price', 750000)->where('postcode', '3220'));
});

it('sends the bill to the agent who pays for themselves, and a change in the middle of the month is right', function (): void {
    ($this->sell)('accelerated', rule: ['credits' => 5]);
    $mia = User::factory()->create(['name' => 'Mia Chen', 'email' => 'mia@example.test']);
    $member = app(People::class)->add($mia, Role::Agent, $this->agency, 'active', ['listings'], pays: 'own');
    $mia->forceFill(['last_role' => (string) $member->id])->save();
    $buy = function (Listing $home) use ($mia): Bill {
        $this->actingAs($mia->refresh())->post('/publish', ['homes' => [$home->id], 'campaign' => 'accelerated'], ['X-Inertia' => 'true'])->assertStatus(409);

        return Bill::query()->latest('id')->firstOrFail();
    };
    $first = ($this->paid)($buy(($this->home)(['agent_id' => $mia->id])));
    expect($first->payer->user_id)->toBe($mia->id)->and($first->agency_id)->toBe($this->agency->id)->and($first->buyer['email'])->toBe('mia@example.test');
    // The credits belong to the agency, where the home is.
    expect(DB::table('ai_purses')->whereNotNull('agency_id')->value('extra'))->toBe(5);
    $this->get("/billing/{$first->id}")->assertOk();
    $this->actingAs($this->owner)->get("/billing/{$first->id}")->assertNotFound();

    // The agency pays from now on. What Mia bought stays hers, also the days still to come.
    $member->update(['pays' => 'agency', 'permissions' => ['listings', 'billing']]);
    $second = ($this->paid)($buy(($this->home)(['agent_id' => $mia->id])));
    expect($second->payer->agency_id)->toBe($this->agency->id);
    ($this->on)('2027-02-01');
    $bills = Bill::query()->whereNotIn('id', [$first->id, $second->id])->get();
    expect($bills->pluck('payer_id')->sort()->values()->all())->toBe(collect([$first->payer_id, $second->payer_id])->sort()->values()->all())->and($bills->pluck('total')->unique()->count())->toBe(1);

    // Without the right to spend, she reaches the bills she owes, and reads the ones of her own homes that the agency pays.
    $member->update(['permissions' => ['listings']]);
    $this->actingAs($mia->refresh())->get('/billing')->assertInertia(fn ($page) => $page->where('payer.name', 'Mia Chen')->where('bills', fn ($bills): bool => collect($bills)->firstWhere('id', $second->id)['payer'] === 'Bay Realty' && collect($bills)->firstWhere('id', $first->id)['payer'] === null));
    $this->get("/billing/{$first->id}")->assertOk();
    $this->get("/billing/{$second->id}")->assertOk()->assertInertia(fn ($page) => $page->where('payer', 'Bay Realty')->where('mayPay', false));
    $this->get("/billing/{$second->id}/pdf")->assertOk();
    $other = User::factory()->create(['name' => 'Leo Other']);
    $other->forceFill(['last_role' => (string) app(People::class)->add($other, Role::Agent, $this->agency, 'active', ['listings'])->id])->save();
    $this->actingAs($other)->get("/billing/{$second->id}")->assertNotFound();
});

it('puts homes on one monthly bill, up to the limit', function (): void {
    app(Settings::class)->set('billing.account-fee', 0, 'test');
    ($this->sell)('accelerated');
    ($this->sell)('extended_sale');
    $publish = fn (Listing $home, string $campaign = 'accelerated') => $this->actingAs($this->owner)->from('/publish')->post('/publish', ['homes' => [$home->id], 'campaign' => $campaign, 'monthly' => true]);
    $publish($home = ($this->home)())->assertSessionHasErrors('order');
    $this->actingAs($this->owner)->put('/admin/money/monthly', ['agency' => $this->agency->id, 'limit' => 2000])->assertNotFound();
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($this->admin)->put('/admin/money/monthly', ['agency' => $this->agency->id, 'limit' => 2000])->assertSessionHasNoErrors();

    $publish($home)->assertRedirect(url('/listings'));
    expect($home->refresh()->status)->toBe(Status::Active)->and(Bill::query()->whereNotNull('number')->count())->toBe(0);
    // Members who shared it can read why nothing stands in their rewards yet.
    $waits = fn (): array => app(Receipts::class)->notPaidYet([$home->id]);
    expect($waits())->toHaveKey($home->id)->and($waits()[$home->id])->toContain('Bay');
    ($this->on)('2027-01-25');
    $publish($gone = ($this->home)(), 'extended_sale')->assertSessionHasNoErrors();
    $publish(($this->home)())->assertSessionHasErrors('order');
    // Taken off again: the first payment is still owed.
    ($this->move)($gone, Status::Withdrawn);
    ($this->on)('2027-01-31');
    expect(Bill::query()->whereNotNull('number')->count())->toBe(0);

    ($this->on)('2027-02-01');
    $bill = Bill::query()->whereNotNull('number')->sole();
    $days = Campaign::days(40000, 20);
    expect($bill->total)->toBe(40000 + array_sum(array_slice($days, 0, 12)) + 40000 + 40000)->and($bill->lines)->toHaveCount(4)->and($bill->lines->filter(fn ($line): bool => str_contains($line->words, '(first payment)')))->toHaveCount(2);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => str_contains($mail->letter->subject, 'to pay by'));
    expect($waits())->toHaveKey($home->id);
    Bill::query()->whereKey($bill->id)->update(['status' => 'paid']);
    expect($waits())->toBe([]);
    Bill::query()->whereKey($bill->id)->update(['status' => 'open']);
    ($this->on)('2027-02-10');
    expect(Bill::query()->whereNotNull('number')->count())->toBe(1);
    $this->travelTo(CarbonImmutable::parse('2027-03-02 09:00', 'Australia/Melbourne'));
    $this->artisan('billing:run');
    expect(Bill::query()->whereNotNull('number')->count())->toBe(2)->and((int) Bill::query()->latest('id')->value('total'))->toBe(array_sum(array_slice($days, 12)));
});

it('says three days before that money will be taken', function (): void {
    ($this->sell)('extended_sale');
    ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    Mail::fake();
    ($this->on)('2027-02-15');
    Mail::assertNothingQueued();
    ($this->on)('2027-02-16');
    $this->artisan('billing:run');
    Mail::assertQueued(LetterMail::class, 1);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->subject === 'We take $400 on 19 February' && in_array('From: Visa ending 4242.', $mail->letter->lines, true));
});

it('never takes money for a home that is not complete, also when a CRM sent it', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)(['street_number' => null, 'street' => null]);
    $this->actingAs($this->owner)->get('/publish')->assertInertia(fn ($page) => $page->where('homes.0.ready', false));
    $this->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale'])->assertSessionHasErrors(['order' => 'Geelong VIC 3220 still needs: The street, suburb, state and postcode.']);
    expect(Bill::query()->count())->toBe(0)->and($home->refresh()->status->value)->toBe('draft');
    $this->get('/listings')->assertInertia(fn ($page) => $page->where('forPackage', 0));
    $home->update(['street_number' => '1', 'street' => 'Bay Road']);
    $this->get('/listings')->assertInertia(fn ($page) => $page->where('forPackage', 1));
});

it('opens the payment page with a card when Stripe refuses another way to pay', function (): void {
    ($this->sell)('extended_sale');
    app(Settings::class)->set('billing.debit', true, 'test');
    $this->stripe->refuses = fn (array $with): ?string => in_array('au_becs_debit', $with['allowed_payment_method_types'] ?? [], true) ? 'The payment method type provided: au_becs_debit is invalid.' : null;
    ($this->buy)(($this->home)(), 'extended_sale');
    expect(array_column(array_column($this->stripe->to('checkout/sessions'), 'with'), 'allowed_payment_method_types'))->toBe([['card', 'au_becs_debit'], ['card']]);
});

it('says why with a test key when the payment page cannot open', function (): void {
    ($this->sell)('extended_sale');
    $this->stripe->refuses = fn (array $with): ?string => 'Your account cannot do this yet.';
    $home = ($this->home)();
    $this->actingAs($this->owner)->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale'])->assertSessionHasErrors(['order' => 'The payment page did not open. Nothing was paid. Please try again in a moment. For the SRE team, Stripe says: Your account cannot do this yet.']);
});

it('keeps the days of a phased release until the home starts', function (): void {
    ($this->sell)('phased_release');
    $home = ($this->home)();
    $bill = ($this->buy)($home, 'phased_release', ['agent_days' => 3, 'early_days' => 2, 'soon_days' => 2]);
    ($this->paid)($bill);
    $phase = DB::table('home_phases')->where('listing_id', $home->id)->first();
    expect($phase)->not->toBeNull()->and((int) CarbonImmutable::parse($phase->started_at)->diffInDays($phase->early_until))->toBe(5)->and((int) CarbonImmutable::parse($phase->early_until)->diffInDays($phase->soon_until))->toBe(2);
});

it('sends no field that Stripe took away, for a payment page and for a saved card', function (): void {
    ($this->sell)('extended_sale');
    ($this->paid)(($this->buy)(($this->home)(), 'extended_sale'));
    ($this->on)('2027-02-19');

    expect($this->stripe->to('checkout/sessions')[0]['with']['allowed_payment_method_types'])->toBe(['card'])
        ->and($this->stripe->to('payment_intents')[0]['with']['allowed_payment_method_types'])->toBe(['card'])
        ->and(Bill::query()->latest('id')->first()?->status)->toBe('paid');

    foreach ($this->stripe->asked as $one) {
        expect($one['with'])->not->toHaveKey('payment_method_types');
    }
});

it('writes the bill of an agent who may not spend for the agency on their own name, so they can open it', function (): void {
    $agent = User::factory()->create(['name' => 'Noah Agent']);
    $member = app(People::class)->add($agent, Role::Agent, $this->agency, 'active');
    $member->update(['permissions' => ['listings']]);

    $payer = Payer::for($agent, $member->refresh()->context());
    expect($payer->user_id)->toBe($agent->id)->and(Payer::seenBy($agent, $member->context()))->toBe([$payer->id])
        // What the whole agency shares stays on its name.
        ->and(Payer::for($agent, $member->context(), true)->agency_id)->toBe($this->agency->id);
});

it('asks Stripe before an order is thrown away, for the day its message is lost', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)();
    $bill = ($this->buy)($home, 'extended_sale');
    $this->stripe->pay($bill);
    $this->travel(4)->hours();
    $this->artisan('billing:run');

    expect($bill->refresh()->status)->toBe('paid')->and($home->refresh()->status)->toBe(Status::Active);
});

it('lets an agent pay with the money of the agency, and ask the owner when the agency says no', function (): void {
    ($this->sell)('extended_sale');
    $mia = User::factory()->create(['name' => 'Mia Chen']);
    $member = app(People::class)->add($mia, Role::Agent, $this->agency, 'active', array_column(Permission::usual(Role::Agent), 'value'));
    $mia->forceFill(['last_role' => (string) $member->id])->save();
    $home = ($this->home)(['agent_id' => $mia->id]);
    $this->actingAs($mia->refresh())->get('/publish')->assertInertia(fn ($page) => $page->where('mayPay', true)->where('payer', 'Bay Realty'));
    $this->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale'], ['X-Inertia' => 'true'])->assertStatus(409);
    expect(Bill::query()->sole()->payer->agency_id)->toBe($this->agency->id);
    // The page after paying opens for whoever paid, and only for them.
    $bill = Bill::query()->sole();
    $this->get("/billing/{$bill->id}/done")->assertRedirect();
    $this->get("/billing/{$bill->id}")->assertOk();
    $jack = User::factory()->create();
    $jack->forceFill(['last_role' => (string) app(People::class)->add($jack, Role::Agent, $this->agency, 'active', array_column(Permission::usual(Role::Agent), 'value'))->id])->save();
    $this->actingAs($jack)->get("/billing/{$bill->id}")->assertNotFound();
    $this->actingAs($mia->refresh());
    // Paying for a home does not open the books of the agency.
    $this->get('/billing')->assertInertia(fn ($page) => $page->has('bills', 0)->where('payer.name', 'Mia Chen'));

    $member->update(['permissions' => ['listings']]);
    $this->actingAs($mia->refresh())->get('/publish')->assertInertia(fn ($page) => $page->where('mayPay', false));
    $this->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale'])->assertForbidden();
    $this->post('/publish/ask', ['homes' => [$home->id], 'campaign' => 'extended_sale'])->assertSessionHasNoErrors();
    $this->post('/publish/ask', ['homes' => [$home->id], 'campaign' => 'extended_sale']);
    $told = DB::table('alerts')->where('user_id', $this->owner->id)->pluck('title')->all();
    expect($told)->toHaveCount(1)->and($told[0])->toContain('Mia');
    $this->post('/publish/ask', ['homes' => [($this->home)(['agent_id' => $this->owner->id])->id]])->assertSessionHasErrors('order');
});

it('lets an agent choose who pays for a home', function (): void {
    ($this->sell)('accelerated');
    $mia = User::factory()->create(['name' => 'Mia Chen']);
    $mia->forceFill(['last_role' => (string) app(People::class)->add($mia, Role::Agent, $this->agency, 'active')->id])->save();
    $send = fn (string $who) => $this->actingAs($mia)->post('/publish', ['homes' => [($this->home)(['agent_id' => $mia->id])->id], 'campaign' => 'accelerated', 'who' => $who], ['X-Inertia' => 'true']);

    $this->actingAs($mia)->get('/publish')->assertInertia(fn ($page) => $page->where('mayChoose', true));
    $send('me')->assertStatus(409);
    expect(Bill::query()->latest('id')->first()->payer->only(['user_id', 'agency_id']))->toBe(['user_id' => $mia->id, 'agency_id' => null]);
    // The agency pays in its own login, never on the page of the agent.
    $send('agency')->assertSessionHasErrors('order');
    expect(Bill::query()->count())->toBe(1);

    $this->post('/publish/ask', ['homes' => [($this->home)(['agent_id' => $mia->id])->id]])->assertSessionHas('message', 'Olivia Owner looks at it now and pays for the package. Then your listing is active, and you get a message.');
    $this->actingAs($this->owner)->get('/publish')->assertInertia(fn ($page) => $page->where('mayChoose', false));
});

it('asks Stripe itself when the news of a payment got lost, so nobody pays twice', function (): void {
    ($this->sell)('extended_sale');
    $home = ($this->home)();
    $bill = ($this->buy)($home, 'extended_sale');
    $this->stripe->pay($bill);
    $this->actingAs($this->owner)->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale'], ['X-Inertia' => 'true'])->assertSessionHasErrors(['order' => Checkout::PAID]);
    expect($bill->refresh()->status)->toBe('paid')->and($home->refresh()->status)->toBe(Status::Active)->and(Bill::query()->count())->toBe(1);
});

it('puts the advert places on sale on a test site, once', function (): void {
    Product::query()->create(['kind' => 'advert', 'name' => 'End of the page', 'rule' => (new Rule(days: 30, spot: 1))->toArray()])->prices()->create(['starts_on' => '2026-01-01', 'rows' => [['amount' => 9000]]]);
    app(BillingSamples::class)->add();
    expect(Product::query()->where('kind', 'advert')->sole()->is_on)->toBeTrue();
    // What HQ turns off later stays off.
    Product::query()->where('kind', 'advert')->update(['is_on' => false]);
    app(BillingSamples::class)->add();
    expect(Product::query()->where('kind', 'advert')->sole()->is_on)->toBeFalse();
});

it('opens the page after paying for every role, and what was bought is there', function (): void {
    foreach ([Role::Buyer, Role::Community, Role::Socialiser, Role::BuyersAgent] as $role) {
        $user = User::factory()->create();
        app(People::class)->add($user, $role, null, 'active');
        $payer = Payer::for($user, null);
        $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $user->id, 'kind' => 'early', 'status' => 'paid', 'total' => 1995, 'gst' => 181, 'number' => 'SRE-X'.$user->id, 'issued_on' => today(), 'due_on' => today(), 'paid_at' => now(), 'seller' => [], 'buyer' => []]);
        $this->actingAs($user)->get("/billing/{$bill->id}/done")->assertRedirect('/early/homes');
        $this->get("/billing/{$bill->id}")->assertOk();
        $this->get('/billing')->assertOk()->assertInertia(fn ($page) => $page->has('bills', 1));
        // Not the bill of somebody else.
        $this->actingAs(User::factory()->create())->get("/billing/{$bill->id}")->assertNotFound();
    }
});

it('goes back to the bill itself after a fee for a referral, with the paper on it', function (): void {
    $payer = Payer::for($this->owner, null);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'kind' => 'referral', 'status' => 'paid', 'total' => 332000, 'gst' => 30182, 'number' => 'SRE-X7', 'issued_on' => today(), 'due_on' => today(), 'paid_at' => now(), 'seller' => [], 'buyer' => []]);
    $this->actingAs($this->owner)->get("/billing/{$bill->id}/done")->assertRedirect("/billing/{$bill->id}");
});

it('says on the invoice itself what went back', function (): void {
    $payer = Payer::for($this->owner, null);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'kind' => 'listing', 'status' => 'paid', 'total' => 60000, 'gst' => 5455, 'number' => 'SRE-X8', 'issued_on' => today(), 'due_on' => today(), 'paid_at' => now(), 'seller' => ['gst' => true], 'buyer' => []]);
    $paper = fn (): string => view('paper.bill', ['bill' => $bill->fresh(['lines', 'refunds']), 'back' => null, 'logo' => null])->render();
    expect($paper())->toContain('>Paid<')->not->toContain('Refunds');
    $bill->refunds()->create(['number' => 'SRE-R1', 'amount' => 20000, 'gst' => 1818, 'reason' => 'Sold on day 10', 'status' => 'done']);
    expect($paper())->toContain('Paid, part refunded')->toContain('SRE-R1')->toContain('Sold on day 10')->toContain('$400.00');
    $bill->refunds()->create(['number' => 'SRE-R2', 'amount' => 40000, 'gst' => 3637, 'reason' => 'The rest', 'status' => 'waiting']);
    // One that failed gave nothing back.
    $bill->refunds()->create(['number' => 'SRE-R3', 'amount' => 100, 'gst' => 0, 'reason' => 'Never', 'status' => 'failed']);
    expect($paper())->toContain('>Refunded<')->toContain('$0.00')->not->toContain('SRE-R3');
});

it('says what a package costs before there is a listing', function (): void {
    ($this->sell)('extended_sale');
    $this->get('/publish/cost')->assertRedirect('/login');
    $this->actingAs($this->owner)->get('/publish/cost')->assertInertia(fn ($page) => $page->component('billing/estimate')->where('asked.value', null)->where('sides.agent.0.full', null));
    // The same sum that the page to publish asks for.
    $this->get('/publish/cost?kind=residential&for=sale&value=450,000')->assertInertia(fn ($page) => $page->has('sides.agent', 1)->where('sides.agent.0.full', 80000)->where('sides.agent.0.now', 40000));
    $this->get('/publish/cost?value=750000')->assertInertia(fn ($page) => $page->where('sides.agent.0.full', 120000));
    $this->get('/publish/cost?for=rent&value=500')->assertInertia(fn ($page) => $page->has('sides.agent', 0)->missing('sides.seller'));
    $this->get('/publish/cost?kind=nothing&value=-5')->assertInertia(fn ($page) => $page->where('asked.kind', 'residential'));
});

it('costs more to pay later, as HQ says, and never more to pay now', function (): void {
    ($this->sell)('extended_sale');
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($this->admin)->put('/admin/money/monthly', ['agency' => $this->agency->id, 'limit' => 2000])->assertSessionHasNoErrors();
    $home = ($this->home)();
    // 5% is where it starts (Wes, 1 January 2027). The page says both prices before anyone presses.
    $this->actingAs($this->owner)->get("/publish?homes={$home->id}")->assertInertia(fn ($page) => $page->where('extra', 5)->where('homes.0.fees.extended_sale', ['now' => 40000, 'full' => 80000, 'later' => ['now' => 42000, 'full' => 84000]]));
    $this->from('/publish')->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale', 'monthly' => true])->assertSessionHasNoErrors();
    expect(Bill::query()->latest('id')->first()->lines->sole()->only(['amount', 'full_amount']))->toBe(['amount' => 42000, 'full_amount' => 84000])->and(Bill::query()->latest('id')->first()->lines->sole()->words)->toContain('with 5% admin fee');
    expect((int) FeePart::query()->sum('amount'))->toBe(84000);
    expect(($this->buy)(($this->home)(), 'extended_sale')->total)->toBe(40000);
    // HQ changes it, with a reason, on the page of the packages.
    $this->actingAs($this->admin)->get('/admin/packages')->assertInertia(fn ($page) => $page->where('numbers.homes.0.value', 5));
    $this->put('/admin/settings/billing.account-fee', ['value' => 25, 'reason' => 'Wes said so'])->assertSessionHasNoErrors();
    $this->put('/admin/settings/billing.account-fee', ['value' => 101, 'reason' => 'Too much'])->assertSessionHasErrors('value');
    $other = ($this->home)();
    $this->actingAs($this->owner)->get("/publish?homes={$other->id}")->assertInertia(fn ($page) => $page->where('extra', 25));
});

it('shows an agent and HQ what waits for the monthly bill of the agency, since no invoice is there yet', function (): void {
    ($this->sell)('extended_sale', "300000\t600\n400000\t700\n1000000\t1200");
    app(Settings::class)->set('billing.account-fee', 10, 'test');
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($this->admin)->put('/admin/money/monthly', ['agency' => $this->agency->id, 'limit' => 5000])->assertSessionHasNoErrors();
    $agents = array_map(function (string $name): User {
        $user = User::factory()->create(['name' => $name]);
        $member = app(People::class)->add($user, Role::Agent, $this->agency, 'active');
        // They may not see the money of the agency.
        $member->update(['permissions' => ['listings']]);
        $user->forceFill(['last_role' => (string) $member->id])->save();

        return $user;
    }, ['Priya Agent', 'Noah Agent']);
    ($this->on)('2027-02-02');
    $home = ($this->home)(['agent_id' => $agents[0]->id, 'price' => 300000]);
    $this->actingAs($this->owner)->from('/publish')->post('/publish', ['homes' => [$home->id], 'campaign' => 'extended_sale', 'monthly' => true])->assertSessionHasNoErrors();
    app(Listings::class)->save($home->refresh(), ['price' => 400000], null);
    $this->artisan('billing:run');
    ($this->move)($home, Status::Sold);
    $this->artisan('billing:run');
    $rows = $this->actingAs($agents[0])->get('/billing')->assertOk()->inertiaProps('coming');
    $why = implode(' | ', array_column($rows, 'why'));
    expect(collect($rows)->pluck('amount')->sort()->values()->all())->toBe([11000, 33000, 33000])->and(array_unique(array_column($rows, 'on')))->toBe(['2027-03-01'])->and($rows[0]['payer'])->toBe('Bay Realty')->and($why)->toContain('first payment')->toContain('the difference')->toContain('the rest');
    // Another agent of the same office does not read it, and the owner does.
    expect($this->actingAs($agents[1])->get('/billing')->inertiaProps('coming'))->toBe([])->and($this->actingAs($this->owner)->get('/billing')->inertiaProps('coming'))->toHaveCount(3);
    expect($this->actingAs($this->admin)->get('/admin/invoices')->inertiaProps('coming'))->toHaveCount(3)->and($this->get('/admin/invoices?search=nobody')->inertiaProps('coming'))->toBe([])->and($this->get('/admin/invoices?kind=early')->inertiaProps('coming'))->toBe([]);
    ($this->on)('2027-03-01');
    expect($this->get('/admin/invoices')->inertiaProps('coming'))->toBe([])->and(Bill::query()->whereNotNull('number')->sole()->total)->toBe(77000);
});

it('says nothing about the secret while Stripe is switched off', function (): void {
    app()->instance(Credentials::class, new class implements Credentials
    {
        public function for(string $service): ?array
        {
            return null;
        }
    });
    $this->call('POST', '/stripe/news', server: ['HTTP_STRIPE_SIGNATURE' => 't='.now()->getTimestamp().',v1='.str_repeat('a', 64)], content: '{}')->assertStatus(503);
    expect(app(ServiceNotes::class)->has('stripe'))->toBeFalse();
});
