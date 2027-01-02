<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Book;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Subscriptions\Contracts\Subscribers;
use App\Modules\Subscriptions\Plan;
use App\Modules\Subscriptions\Subscription;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'Australia/Melbourne'));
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
    app(Features::class)->change('billing.on', Audience::Everyone, 'test');
    $this->up = [];
    $above = null;

    foreach (range(6, 1) as $level) {
        $above = $this->up[$level] = User::factory()->create(['introduced_by' => $above?->id]);
    }

    $this->noah = User::factory()->create(['name' => 'Noah Reid', 'introduced_by' => $above->id]);
    $this->noah->forceFill(['last_role' => (string) app(People::class)->add($this->noah, Role::Agent, null, 'active')->id])->save();
    $this->pay = function (): Bill {
        $bill = Bill::query()->where('status', 'cart')->sole();
        app(Book::class)->settle($bill->id, ['id' => "pi_{$bill->id}", 'currency' => 'aud', 'amount_received' => $bill->total, 'setup_future_usage' => 'off_session', 'payment_method' => ['id' => 'pm_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']]]);

        return $bill->refresh();
    };
    $this->on = function (string $day): void {
        $this->travelTo(CarbonImmutable::parse("{$day} 09:00", 'Australia/Melbourne'));
        $this->artisan('subscriptions:look')->assertSuccessful();
    };
    $this->alerts = fn (): array => DB::table('alerts')->where('user_id', $this->noah->id)->orderBy('id')->pluck('title')->all();
    $this->mayPublish = fn (): bool => app(Subscribers::class)->mayPublish($this->noah->id, null);
});

it('starts with free days, reminds, and holds back new homes only when they are over', function (): void {
    $this->actingAs($this->noah)->get('/subscription')->assertOk()->assertInertia(fn ($page) => $page->component('subscriptions/mine')->where('one.status', 'trial')->where('one.left', 30)->where('one.month', 4900)->where('one.year', 49000));
    $this->get('/subscription');
    expect(Subscription::query()->count())->toBe(1);
    ($this->on)('2027-01-24');
    ($this->on)('2027-01-25');
    ($this->on)('2027-01-30');
    ($this->on)('2027-01-31');
    expect(($this->alerts)())->toBe(['Your free days end on Sunday 31 January', 'Your free days end on Sunday 31 January'])->and(($this->mayPublish)())->toBeTrue();
    ($this->on)('2027-02-01');
    expect(Subscription::query()->sole()->status)->toBe('over')->and(($this->mayPublish)())->toBeFalse();

    $home = Listing::query()->create(['agent_id' => $this->noah->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'withdrawn', 'street_number' => '1', 'street' => 'Sample Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'price' => 500000, 'headline' => 'A home', 'description' => 'A home']);
    $why = '';
    try {
        app(Listings::class)->move($home, Status::Active, $this->noah);
    } catch (ValidationException $problem) {
        $why = $problem->getMessage();
    }
    expect($why)->not->toBe('');
    app(Settings::class)->set('subscriptions.needed', false, 'test');
    expect(($this->mayPublish)())->toBeTrue();
});

it('adds the paid month after the free days, and divides the money over six people', function (): void {
    $this->actingAs($this->noah)->get('/subscription');
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true'])->assertStatus(409);
    // Pressed again: still one bill to pay.
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true'])->assertStatus(409);
    $bill = ($this->pay)();
    $one = Subscription::query()->sole();
    expect($bill->total)->toBe(4900)->and($one->status)->toBe('active')->and($one->paid_until->toDateString())->toBe('2027-02-28');
    $net = 4900 - 445;
    $parts = DB::table('subscription_parts')->orderBy('level')->get();
    expect($parts->pluck('user_id')->all())->toBe(array_map(fn (int $at): int => $this->up[$at]->id, range(1, 6)))
        ->and($parts->pluck('cents')->map(intval(...))->all())->toBe(array_map(fn (int $share): int => intdiv($net * $share, 10000), [2000, 1000, 500, 300, 100, 100]));
    expect((int) DB::table('subscription_payments')->value('divided'))->toBe($net);
    $this->get('/subscription')->assertInertia(fn ($page) => $page->has('one.payments', 1)->where('one.next', 4900));
});

it('goes on from the same card, gives days when the card fails, and stops when asked', function (): void {
    $this->actingAs($this->noah)->get('/subscription');
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true']);
    ($this->pay)();
    ($this->on)('2027-02-28');
    $one = Subscription::query()->sole();
    expect($one->paid_until->toDateString())->toBe('2027-03-28')->and(DB::table('subscription_payments')->count())->toBe(2);

    $this->card = 'no';
    ($this->on)('2027-03-28');
    expect($one->refresh()->status)->toBe('late')->and(($this->mayPublish)())->toBeTrue()->and(($this->alerts)())->toContain('Your card did not work');
    ($this->on)('2027-04-05');
    expect($one->refresh()->status)->toBe('over')->and(($this->mayPublish)())->toBeFalse();

    $this->card = 'succeeded';
    $this->post('/subscription', ['cycle' => 'year'], ['X-Inertia' => 'true'])->assertStatus(409);
    ($this->pay)();
    expect($one->refresh()->paid_until->toDateString())->toBe('2028-04-05');
    $this->put('/subscription', ['stops' => true])->assertSessionHasNoErrors();
    ($this->on)('2028-04-05');
    expect(DB::table('subscription_payments')->count())->toBe(3);
    ($this->on)('2028-04-06');
    expect($one->refresh()->status)->toBe('over');
});

it('lets the agency pay for its agents, and SRE change everything', function (): void {
    $boss = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $boss->id]);
    $boss->forceFill(['last_role' => (string) app(People::class)->add($boss, Role::Agency, $agency, 'active')->id])->save();
    $mia = User::factory()->create();
    $mia->forceFill(['last_role' => (string) app(People::class)->add($mia, Role::Agent, $agency, 'active')->id])->save();
    $this->actingAs($mia)->get('/subscription')->assertInertia(fn ($page) => $page->where('isCovered', true)->where('one', null));
    $this->actingAs($boss)->get('/subscription')->assertInertia(fn ($page) => $page->where('one.month', 14900));

    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => null]))->get('/admin/subscriptions')->assertOk()->assertInertia(fn ($page) => $page->has('plans', 2)->has('levels', 6)->where('found', 1)->where('on', true)->where('pays', true));
    $plan = Plan::query()->where('name', 'Agent')->sole();
    $form = ['name' => 'Agent', 'roles' => ['agent'], 'points' => ['One'], 'monthly' => 5900, 'yearly' => 59000, 'trial_days' => 14, 'later_after' => 365, 'later_monthly' => 7900, 'later_yearly' => 79000, 'is_on' => true];
    $this->put("/admin/subscriptions/plans/{$plan->id}", [...$form, 'roles' => ['agency']])->assertSessionHasErrors('roles');
    $this->put("/admin/subscriptions/plans/{$plan->id}", [...$form, 'later_monthly' => null])->assertSessionHasErrors('later_monthly');
    $this->put("/admin/subscriptions/plans/{$plan->id}", $form)->assertSessionHasNoErrors();
    expect((new Subscription(['started_on' => '2026-01-01', 'trial_until' => '2026-01-01']))->setRelation('plan', $plan->refresh())->price('month'))->toBe(7900);
    $this->put('/admin/subscriptions/levels', ['levels' => [9000, 1000, 1, 0, 0, 0]])->assertSessionHasErrors('levels');
    $this->put('/admin/subscriptions/levels', ['levels' => [2500, 500, 0, 0, 0, 0]])->assertSessionHasNoErrors();
    $this->post('/admin/subscriptions/'.Subscription::query()->sole()->id.'/days', ['days' => 10])->assertSessionHasNoErrors();
    expect(Subscription::query()->sole()->until()->toDateString())->toBe('2027-02-10');
});

it('changes from monthly to yearly for the difference, and back to monthly without losing a day', function (): void {
    $this->actingAs($this->noah)->get('/subscription');
    ($this->on)('2027-02-10');
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true'])->assertStatus(409);
    ($this->pay)();
    ($this->on)('2027-02-20');
    // 18 paid days are left until 10 March: 18 x 49 x 12 / 365.
    $credit = (int) round(18 * 4900 * 12 / 365);
    $this->get('/subscription')->assertInertia(fn ($page) => $page->where('one.more.pay', 49000 - $credit)->where('one.more.from', '2027-02-20'));
    $this->post('/subscription', ['cycle' => 'year'], ['X-Inertia' => 'true'])->assertStatus(409);
    $one = Subscription::query()->sole();
    // The payment page is open, and nothing has changed yet.
    expect($one->cycle)->toBe('month')->and($one->paid_until->toDateString())->toBe('2027-03-10');
    expect(($this->pay)()->total)->toBe(49000 - $credit)->and($one->refresh()->cycle)->toBe('year')->and($one->paid_until->toDateString())->toBe('2028-02-20');

    $this->post('/subscription', ['cycle' => 'month'])->assertSessionHasErrors('cycle');
    $this->put('/subscription/next', ['cycle' => 'month'])->assertSessionHasNoErrors();
    $this->get('/subscription')->assertInertia(fn ($page) => $page->where('one.next', 4900)->where('one.nextCycle', 'month')->where('one.more', null));
    ($this->on)('2028-02-20');
    expect($one->refresh()->only(['cycle', 'next_cycle', 'status']))->toBe(['cycle' => 'month', 'next_cycle' => null, 'status' => 'active'])->and($one->paid_until->toDateString())->toBe('2028-03-20');
    expect(Bill::query()->latest('id')->value('total'))->toBe(4900);
});

it('keeps the month of someone who closed the payment page of the year', function (): void {
    $this->actingAs($this->noah)->get('/subscription');
    ($this->on)('2027-02-10');
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true']);
    ($this->pay)();
    $this->post('/subscription', ['cycle' => 'year'], ['X-Inertia' => 'true']);
    ($this->on)('2027-03-10');
    expect(Subscription::query()->sole())->cycle->toBe('month')->paid_until->toDateString()->toBe('2027-04-10');
});

it('closes the work pages when nothing is paid, and leaves buyers their answers', function (): void {
    foreach (['leads.on', 'inbox.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->actingAs($this->noah)->get('/dashboard')->assertOk();
    $this->get('/subscription');
    ($this->on)('2027-02-05');
    $this->get('/dashboard')->assertRedirect('/subscription')->assertSessionHas('tone', 'bad');
    $this->post('/leads', [])->assertRedirect('/subscription');
    $this->getJson('/contacts')->assertStatus(402);
    foreach (['/enquiries', '/messages', '/subscription', '/profile'] as $page) {
        $this->get($page)->assertOk();
    }
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true']);
    ($this->pay)();
    $this->get('/dashboard')->assertOk();

    ($this->on)('2027-04-20');
    $this->get('/dashboard')->assertRedirect();
    app(Settings::class)->set('subscriptions.locks', false, 'test');
    $this->get('/dashboard')->assertOk();
});

it('shows a member who paid under them, and what they get', function (): void {
    app(Features::class)->change('module.network', Audience::Everyone, 'test');
    $this->actingAs($this->noah)->get('/subscription');
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true']);
    ($this->pay)();
    $this->up[1]->forceFill(['last_role' => (string) app(People::class)->add($this->up[1], Role::Socialiser, null, 'active')->id])->save();
    $props = $this->actingAs($this->up[1])->get('/network')->assertOk()->inertiaProps('subscriptions');
    expect($props['coming'])->toBe(891)->and($props['payments'])->toHaveCount(1)->and($props['payments'][0])->toMatchArray(['person' => 'Noah Reid', 'level' => 1, 'share' => '20%', 'cents' => 891, 'isReady' => false]);
});

it('uses the percentages of the plan when it has its own', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $plan = Plan::query()->where('name', 'Agent')->sole();
    $form = ['name' => 'Agent', 'roles' => ['agent'], 'points' => [], 'monthly' => 4900, 'yearly' => 49000, 'trial_days' => 30, 'is_on' => true];
    $this->actingAs($hq)->put("/admin/subscriptions/plans/{$plan->id}", [...$form, 'split' => ['commission' => 5000, 'levels' => [6500, 1200, 800, 600, 500, 401]]])->assertSessionHasErrors('split.levels');
    $this->put("/admin/subscriptions/plans/{$plan->id}", [...$form, 'split' => ['commission' => 10001, 'levels' => [6500, 1200, 800, 600, 500, 400]]])->assertSessionHasErrors('split.commission');
    $this->put("/admin/subscriptions/plans/{$plan->id}", [...$form, 'split' => ['commission' => 5000, 'levels' => [6500, 1200, 800, 600, 500, 400]]])->assertSessionHasNoErrors();

    $this->actingAs($this->noah)->get('/subscription');
    $this->post('/subscription', ['cycle' => 'month'], ['X-Inertia' => 'true']);
    ($this->pay)();
    $net = 4900 - 445;
    // Half of the payment, divided 65, 12, 8, 6, 5 and 4.
    expect(DB::table('subscription_parts')->orderBy('level')->pluck('cents')->map(intval(...))->all())->toBe(array_map(fn (int $share): int => intdiv($net * $share, 10000), [3250, 600, 400, 300, 250, 200]));

    // Back to the usual levels. What was divided stays as it was.
    $this->actingAs($hq)->put("/admin/subscriptions/plans/{$plan->id}", $form)->assertSessionHasNoErrors();
    expect($plan->refresh()->split)->toBeNull()->and((int) DB::table('subscription_parts')->where('level', 1)->value('share'))->toBe(3250);
});

it('shows who gets a part from the day of the payment, and asks nobody to pay twice', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->actingAs($this->noah)->get('/subscription')->assertInertia(fn ($page) => $page->where('one.renews', false));
    $this->post('/subscription', ['cycle' => 'year'], ['X-Inertia' => 'true']);
    ($this->pay)();

    // The year goes on by itself.
    $this->get('/subscription')->assertInertia(fn ($page) => $page->where('one.renews', true)->where('one.more', null));
    $this->post('/subscription', ['cycle' => 'year'])->assertSessionHasErrors('cycle');
    $this->put('/subscription', ['stops' => true]);
    $this->post('/subscription', ['cycle' => 'year'], ['X-Inertia' => 'true'])->assertStatus(409);

    app(Features::class)->change('wallet.on', Audience::Everyone, 'test');
    // Who invited Noah sees it while it waits: whose, which level, how much of what, and the invoice.
    $this->up[1]->forceFill(['last_role' => (string) app(People::class)->add($this->up[1], Role::Socialiser, null, 'active')->id])->save();
    $coming = $this->actingAs($this->up[1])->get('/wallet')->assertOk()->inertiaProps('coming');
    expect($coming)->toHaveCount(1)->and($coming[0]['cents'])->toBe(8909)->and($coming[0]['about'])->toStartWith('Introduction, subscription of Noah, level 1: 20% of $445.45')->and($coming[0]['on'])->not->toBeNull();

    // HQ sees all six levels, and what stays with SRE.
    $hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $paid = $this->actingAs($hq)->get('/admin/subscriptions')->assertOk()->inertiaProps('paid');
    expect($paid)->toHaveCount(1)->and($paid[0]['name'])->toBe('Noah Reid')->and($paid[0]['parts'])->toHaveCount(6)->and($paid[0]['kept'] + array_sum(array_column($paid[0]['parts'], 'cents')))->toBe($paid[0]['divided']);
});

it('asks a new agent to pay first when HQ sets the free days to 0, and takes no day from anybody who has them', function (): void {
    $this->actingAs($this->noah)->get('/subscription')->assertInertia(fn ($page) => $page->where('one.left', 30));
    Plan::query()->where('name', 'Agent')->sole()->update(['trial_days' => 0]);
    $this->get('/subscription')->assertInertia(fn ($page) => $page->where('one.left', 30));
    $this->get('/dashboard')->assertOk();

    $new = User::factory()->create(['name' => 'Ada New']);
    $new->forceFill(['last_role' => (string) app(People::class)->add($new, Role::Agent, null, 'active')->id])->save();
    $this->actingAs($new)->get('/dashboard')->assertRedirect('/subscription');
    $this->get('/subscription')->assertOk()->assertInertia(fn ($page) => $page->where('one.left', 0)->where('isLocked', true));
});
