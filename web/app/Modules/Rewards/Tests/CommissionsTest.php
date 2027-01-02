<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Tests;

use App\Models\User;
use App\Modules\Billing\Bill;
use App\Modules\Billing\Book;
use App\Modules\Billing\Campaign;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Billing\DayRate;
use App\Modules\Billing\FeePlan;
use App\Modules\Billing\Kind;
use App\Modules\Billing\Payer;
use App\Modules\Billing\Product;
use App\Modules\Billing\Refund;
use App\Modules\Groups\Group;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Ledger\Books;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Listings\Status;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Modules\Rewards\Credit;
use App\Modules\Rewards\Engine;
use App\Modules\Rewards\GiftAsk;
use App\Modules\Rewards\Reward;
use App\Modules\Rewards\RewardRule;
use App\Modules\Rewards\RewardsSamples;
use App\Modules\Rewards\RewardsWork;
use App\Modules\Rewards\Source;
use App\Modules\Rewards\Split;
use App\Modules\Rewards\Terms;
use App\Modules\Rewards\Who;
use App\Modules\Sellers\Seller;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The numbers of the story for Hitesh (30 December 2026): $1,000 for 25 days. */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-05 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::fake(['*' => fn () => Http::response(['id' => 're_'.Str::random(8), 'status' => 'succeeded'])]);
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'stripe' ? ['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_1'] : null);
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    // The sums of Wes are without a tax line, so they are easy to compare.
    app(Settings::class)->set('billing.gst', false, 'test');

    // Six people above the agent, each brought in by the next.
    $next = null;
    $this->line = [];
    foreach (range(6, 1) as $level) {
        $one = User::factory()->create(['name' => "Level {$level}"]);
        $one->forceFill(['introduced_by' => $next?->id])->save();
        $this->line[$level] = $next = $one;
    }

    $this->owner = User::factory()->create(['name' => 'Olivia Owner']);
    $this->owner->forceFill(['introduced_by' => $next->id])->save();
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->owner->id]);
    app(People::class)->add($this->owner, Role::Agency, $this->agency, 'active');
    $this->home = fn (string $number = '1'): Listing => Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $this->owner->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => $number, 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 500000, 'published_at' => now()]);

    foreach (['fee', 'social'] as $part) {
        $terms = Split::terms()[$part];
        $rule = RewardRule::query()->create(['name' => $part, 'kind' => 'listing', 'part' => $part, 'status' => 'live', 'live_at' => now(), 'terms' => Terms::from([...$terms, 'check' => 'none'])->toArray()]);
        $rule->update(['series' => $rule->id]);
    }

    $this->pay = function (Listing ...$homes): Bill {
        $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
        $rule = ['campaign' => 'phased_release', 'first' => 100, 'open' => 50, 'days' => 25];
        $package = Product::query()->firstOrCreate(['kind' => Kind::Listing, 'name' => 'Phased Release'], ['is_on' => true, 'rule' => $rule]);
        $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => count($homes) * 100000, 'gst' => (bool) app(Settings::class)->get('billing.gst') ? intdiv(count($homes) * 200000 + 11, 22) : 0]);
        foreach ($homes as $home) {
            $bill->lines()->create(['product_id' => $package->id, 'subject_id' => $home->id, 'words' => 'Phased Release', 'amount' => 100000, 'full_amount' => 100000, 'rule' => $rule]);
        }
        app(Book::class)->settle($bill->id, ['id' => "pi_{$bill->id}", 'amount_received' => $bill->total, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);

        return $bill->refresh();
    };
    $this->to = fn (Listing $home, Status $status) => app(Listings::class)->save($home->refresh(), ['status' => $status], null);
    $this->later = function (int $days): void {
        $this->travel($days)->days();
        $this->artisan('rewards:run --all');
    };
    $this->bonus = fn (Listing $home): int => (int) DB::table('event_log')->where('name', 'reward.bonus')->whereRaw("payload->>'listing_id' = ?", [(string) $home->id])->orderByDesc('id')->value(DB::raw("payload->>'dollars'"));
    // Who shared, and what the people they brought did.
    $this->trail = function (array $brought): void {
        $this->mock(ShareTrail::class, function ($mock) use ($brought): void {
            $mock->shouldReceive('forHome')->andReturn($brought);
            $mock->shouldReceive('sharesDeviceWith')->andReturn([]);
            $mock->shouldReceive('peoplePerDevice', 'busiestHour')->andReturn(0);
            $mock->shouldIgnoreMissing();
        });
    };
    $this->did = fn (User $who, string $person, array $steps): Brought => new Brought($person, null, (string) array_key_last(array_flip($steps)), [['user' => $who->id, 'title' => '1 Bay Road', 'at' => CarbonImmutable::now(), 'own' => false]], CarbonImmutable::now(), array_fill_keys($steps, CarbonImmutable::now()));
    $this->sums = fn (): array => ['introduction' => (int) Reward::query()->whereNotIn('who', ['sre', 'sharer'])->sum(DB::raw('amount - back')), 'snb' => (int) Reward::query()->where('who', 'sharer')->where('status', '<>', 'divided')->sum(DB::raw('amount - back')), 'sre' => (int) Reward::query()->where('who', 'sre')->sum(DB::raw('amount - back'))];
});

it('counts each day as in the table of Wes', function (): void {
    expect(Campaign::days(50000, 25))->toBe(array_map(fn (int $one): int => $one * 100, [38, 37, 35, 34, 32, 31, 29, 28, 26, 25, 23, 22, 20, 18, 17, 15, 14, 12, 11, 9, 8, 6, 5, 3, 2]));
});

it('takes all at the start, and lets the bonus on the card grow each day', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    expect(FeePlan::query()->sole()->parts()->count())->toBe(0)->and(($this->sums)())->toBe(['introduction' => 10000, 'snb' => 40000, 'sre' => 50000]);
    // The day of listing: 40% of $500.
    expect(($this->bonus)($home))->toBe(200);
    ($this->later)(1);
    expect(($this->bonus)($home))->toBe(215);
    ($this->later)(9);
    expect(($this->bonus)($home))->toBe(326);
    ($this->later)(15);
    expect(($this->bonus)($home))->toBe(400);
});

it('gives unused days back when the home is sold on day 10, and divides what was used', function (): void {
    $home = ($this->home)();
    $bill = ($this->pay)($home);
    ($this->later)(10);
    ($this->to)($home, Status::Sold);
    $refund = Refund::query()->sole();
    expect($refund->amount)->toBe(18500)->and($refund->reason)->toBe('Phased Release: day 10 of 25. The unused days go back.')->and($bill->refresh()->refunded)->toBe(18500);
    expect(($this->sums)())->toBe(['introduction' => 8150, 'snb' => 32600, 'sre' => 40750])->and(app(Receipts::class)->forHome($home->id))->toBe(81500);
    expect(app(DayRate::class)->again())->toBe(0)->and(Refund::query()->count())->toBe(1);
});

it('counts the percentages from the price with GST, and SRE pays the GST from its own part', function (): void {
    app(Settings::class)->set('billing.gst', true, 'test');
    $home = ($this->home)();
    ($this->pay)($home);
    $sums = ($this->sums)();
    $first = Reward::query()->where('who', Who::Introducer)->with('source')->first();
    expect($first?->source->withGst())->toBeTrue()->and($first?->pot())->toBe(25000);
    expect($sums['introduction'])->toBe(10000)->and($sums['snb'])->toBe(40000)->and($sums['sre'])->toBeGreaterThanOrEqual(40908)->toBeLessThanOrEqual(40910);
    ($this->later)(10);
    ($this->to)($home, Status::Sold);
    $sums = ($this->sums)();
    // $815 was used: 10% is $81.50, 40% is $326, and SRE keeps the rest without the GST.
    expect($sums['introduction'])->toBeGreaterThanOrEqual(8149)->toBeLessThanOrEqual(8151)->and($sums['snb'])->toBeGreaterThanOrEqual(32599)->toBeLessThanOrEqual(32601)->and(array_sum($sums))->toBeGreaterThanOrEqual(74089)->toBeLessThanOrEqual(74092);
});

it('gives nothing back after day 25, and pays 65, 12, 8, 6, 5 and 4 percent up the line', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->later)(60);
    ($this->to)($home, Status::Sold);
    ($this->later)(14);
    expect(Refund::query()->count())->toBe(0);
    foreach ([1 => 6500, 2 => 1200, 3 => 800, 4 => 600, 5 => 500, 6 => 400] as $level => $cents) {
        expect((int) Reward::query()->where(['user_id' => $this->line[$level]->id, 'status' => 'ready'])->sum('amount'))->toBe($cents);
    }
});

it('pays the introducer the part for the listing after two weeks, and the days only when the package is over', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->later)(14);
    $mine = fn (string $status): int => (int) Reward::query()->where(['user_id' => $this->line[1]->id, 'status' => $status])->sum(DB::raw('amount - back'));
    expect($mine('ready'))->toBe(3250)->and($mine('waiting'))->toBe(3250);
    ($this->to)($home, Status::Sold);
    // 14 days cost $398 of the $500, so $102 went back. The part that was paid out is not touched.
    expect($mine('ready'))->toBe(3250)->and(Refund::query()->sole()->amount)->toBe(10200)->and($mine('waiting'))->toBe(2587);
});

it('does not count the days of a pause', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->later)(5);
    ($this->to)($home, Status::OffMarket);
    $this->travel(2)->days();
    expect(app(PackageLife::class)->of([$home->id])[$home->id]['rate'])->toMatchArray(['day' => 5, 'paused' => true, 'used' => 67600, 'back' => 32400]);
    ($this->to)($home, Status::Active);
    ($this->later)(5);
    expect(app(PackageLife::class)->of([$home->id])[$home->id]['rate'])->toMatchArray(['day' => 10, 'paused' => false, 'back' => 18500]);
    ($this->to)($home, Status::Sold);
    expect(Refund::query()->sole()->amount)->toBe(18500);
});

it('pays the whole bonus when the home is taken off for good, and gives nothing back', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    [$ana] = User::factory()->count(1)->create();
    ($this->trail)([($this->did)($ana, 'lead:900', ['opened', 'asked'])]);
    ($this->later)(10);
    ($this->to)($home, Status::OffMarket);
    expect(Reward::query()->where('who', Who::Sharer)->sole()->ready_on)->toBeNull();
    // The agent does not bring it back in time.
    $this->travel(8)->days();
    $this->artisan('billing:packages');
    expect(FeePlan::query()->sole()->status)->toBe('over')->and(Refund::query()->count())->toBe(0);
    ($this->later)(14);
    expect((int) Reward::query()->where(['user_id' => $ana->id, 'status' => 'ready'])->sum('amount'))->toBe(40000);
});

it('takes back only from the home that was sold when two are on one invoice', function (): void {
    [$one, $two] = [($this->home)('1'), ($this->home)('2')];
    ($this->pay)($one, $two);
    ($this->later)(10);
    ($this->to)($one, Status::Sold);
    $left = fn (Listing $home): int => (int) Source::query()->where('subject_id', $home->id)->sum(DB::raw('amount - back'));
    expect($left($one))->toBe(81500)->and($left($two))->toBe(100000)->and(app(Receipts::class)->forHome($two->id))->toBe(100000);
});

it('divides the bonus among everyone by points, as in the example', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->later)(25);
    $all = User::factory()->count(7)->create();
    ($this->trail)([
        // 194 points, and the buyer.
        ($this->did)($all[0], 'lead:901', ['asked', 'came', 'bought']), ($this->did)($all[1], 'lead:902', ['asked', 'came', 'offered']), ($this->did)($all[2], 'lead:903', ['asked', 'came']), ($this->did)($all[3], 'lead:904', ['booked']), ($this->did)($all[4], 'lead:905', ['asked']), ($this->did)($all[6], 'lead:907', ['asked']),
        // Only looked, so no points.
        ($this->did)($all[5], 'visitor:1', ['opened']),
    ]);
    ($this->to)($home, Status::Sold);
    ($this->later)(14);
    $got = fn (int $at): int => (int) Reward::query()->where(['user_id' => $all[$at]->id, 'status' => 'ready'])->sum('amount');
    $points = [194, 84, 44, 20, 12, 0, 12];
    foreach ($points as $at => $one) {
        expect(abs($got($at) - 40000 * $one / array_sum($points)))->toBeLessThan(2);
    }
    // Everyone who did something real earns, also the sixth (Wes, 1 January 2027).
    expect($got(5))->toBe(0)->and($got(6))->toBeGreaterThan(1300)->and(array_sum(array_map($got, range(0, 6))))->toBe(40000);
    expect(Reward::query()->where('user_id', $all[1]->id)->sole()->why[0])->toBe('Place 2 of the people who shared this home, with 84 points.');
});

it('counts a step less with time, and leaves out who has under 2 percent', function (): void {
    $terms = Terms::from(['shares' => ['sre' => 2000, 'sharer' => 8000], 'credit' => 'top', 'points' => Terms::TOP_POINTS]);
    $day = CarbonImmutable::now();
    $one = fn (int $user, array $steps): Brought => new Brought("lead:{$user}", null, 'asked', [['user' => $user, 'title' => 'x', 'at' => $day->subDays(200), 'own' => false]], $day, $steps);
    $found = Credit::divide($terms, [$one(1, ['bought' => $day]), $one(2, ['asked' => $day->subDays(90)]), $one(3, ['bought' => $day->subDays(180)]), $one(4, ['asked' => $day->subDays(150)])], [], $day);
    expect(array_keys($found))->toBe([1, 2])->and($found[2]['weight'])->toBe(360);
});

it('asks a person when nobody did marketing that counts', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->trail)([]);
    ($this->to)($home, Status::Sold);
    ($this->later)(14);
    $pot = Reward::query()->where('who', Who::Sharer)->sole();
    expect($pot->status)->toBe('check')->and($pot->flags)->toBe(['nobody'])->and(($this->bonus)($home))->toBe(0);
});

it('gives it to the community group that the seller chose, and SRE never chooses', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->trail)([]);
    $seller = User::factory()->create(['name' => 'Grace Nolan', 'email' => 'grace@example.test']);
    Seller::query()->create(['listing_id' => $home->id, 'user_id' => $seller->id, 'email' => $seller->email, 'status' => 'active', 'token' => Str::random(40)]);
    ($this->to)($home, Status::Sold);
    ($this->later)(14);
    $pot = Reward::query()->where('who', Who::Sharer)->sole();
    $ask = GiftAsk::query()->sole();
    expect($pot->status)->toBe('check')->and($ask->state())->toBe('asked')->and(DB::table('alerts')->where('user_id', $seller->id)->pluck('title')->all())->toContain('Choose who gets a gift from your sale')->and(app(RewardsWork::class)->waiting())->toBe([]);
    $group = function (string $name, ?string $suburb, string $abn): int {
        $account = User::factory()->create(['name' => $name]);
        $account->forceFill(['is_group' => true])->save();
        Group::query()->create(['account_id' => $account->id, 'legal_name' => $name, 'abn' => $abn, 'name' => $name, 'status' => 'live', 'page' => ['cause' => 'x', 'aim' => null, 'goal' => null, 'suburb' => $suburb, 'picture' => null]]);

        return $account->id;
    };
    [$any, $food] = [$group('Any Club', 'Torquay', '11111111111'), $group('Geelong Food Bank', 'Geelong', '22222222222')];

    // HQ cannot give before the seller chose.
    $hq = User::factory()->create(['is_staff' => true]);
    app(People::class)->add($hq, Role::Admin, null, 'active');
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($hq)->get("/admin/rewards/{$pot->id}")->assertInertia(fn ($page) => $page->where('gift.state', 'asked')->where('gift.groups.0.name', 'Geelong Food Bank'));
    $this->post("/admin/rewards/{$pot->id}/give", ['reason' => 'I like them'])->assertStatus(409);

    // The link in the message is enough. It does not find anything else.
    $this->app['auth']->forgetGuards();
    $this->get('/gift/'.str_repeat('a', 40))->assertNotFound();
    $this->get("/gift/{$ask->token}")->assertOk()->assertInertia(fn ($page) => $page->component('rewards/gift')->where('money', $pot->left())->has('groups', 2));
    $this->post("/gift/{$ask->token}", [])->assertSessionHasErrors('group');
    $this->post("/gift/{$ask->token}", ['group' => $seller->id])->assertNotFound();
    $this->post("/gift/{$ask->token}", ['wish' => 'Lara Football Club'])->assertSessionHasNoErrors();
    expect($ask->refresh()->state())->toBe('wish')->and(app(RewardsWork::class)->waiting())->toHaveCount(1);
    $this->post("/gift/{$ask->token}", ['group' => $any, 'name' => 'Grace'])->assertSessionHasNoErrors();
    expect($ask->refresh()->state())->toBe('chosen')->and($ask->wish)->toBeNull();

    $this->actingAs($hq)->post("/admin/rewards/{$pot->id}/give", ['reason' => 'The seller chose it'])->assertSessionHasNoErrors();
    $part = Reward::query()->where('parent_id', $pot->id)->sole();
    expect($part->user_id)->toBe($any)->and($part->amount)->toBe($pot->amount)->and($part->status)->toBe('ready')->and($part->why[0])->toBe('A gift from Grace and Social Real Estate. The seller chose your group.')->and(app(Books::class)->prove()['problems'])->toBe([]);
    expect(DB::table('alerts')->where('user_id', $seller->id)->pluck('title')->all())->toContain('Any Club has your gift');
    $this->post("/gift/{$ask->token}", ['group' => $food])->assertNotFound();
});

it('reminds the seller twice, then asks SRE to call, and finds a seller without an account', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    ($this->trail)([]);
    ($this->to)($home, Status::Sold);
    ($this->later)(14);
    $ask = GiftAsk::query()->sole();
    $pot = Reward::query()->where('who', Who::Sharer)->sole();
    // Nobody told us who sells it, so HQ asks the agent.
    expect($ask->state())->toBe('nobody')->and(app(RewardsWork::class)->waiting())->toHaveCount(1);
    $hq = User::factory()->create(['is_staff' => true]);
    app(People::class)->add($hq, Role::Admin, null, 'active');
    $this->withoutMiddleware(EnsureRecentSignIn::class)->actingAs($hq)->post("/admin/rewards/{$pot->id}/seller", [])->assertSessionHasErrors('email');
    $this->post("/admin/rewards/{$pot->id}/seller", ['email' => 'Seller@example.test'])->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('seller@example.test'));
    expect($ask->refresh()->state())->toBe('asked');
    foreach ([3 => 1, 7 => 2, 20 => 2] as $days => $reminders) {
        $this->travelTo($ask->asked_at->addDays($days)->addHour());
        $this->artisan('rewards:run');
        $this->artisan('rewards:run');
        expect($ask->refresh()->reminders)->toBe($reminders);
    }
    expect($ask->state())->toBe('silent')->and(app(RewardsWork::class)->waiting())->toHaveCount(1);

    $account = User::factory()->create(['name' => 'Surf Club']);
    $account->forceFill(['is_group' => true])->save();
    Group::query()->create(['account_id' => $account->id, 'legal_name' => 'Surf Club', 'abn' => '33333333333', 'name' => 'Surf Club', 'status' => 'live', 'page' => ['cause' => 'x', 'aim' => null, 'goal' => null, 'suburb' => null, 'picture' => null]]);
    $this->post("/admin/rewards/{$pot->id}/phone", ['group' => $account->id, 'reason' => 'short'])->assertSessionHasErrors('reason');
    $this->post("/admin/rewards/{$pot->id}/phone", ['group' => $account->id, 'reason' => 'Spoke to Grace today at ten'])->assertSessionHasNoErrors();
    expect($ask->refresh()->by_phone)->toBeTrue();
    $this->post("/admin/rewards/{$pot->id}/give", ['reason' => 'The seller chose it'])->assertSessionHasNoErrors();
    expect((int) Reward::query()->where('user_id', $account->id)->sum('amount'))->toBe($pot->amount);
});

it('pays the line of the introducer for everything that is bought', function (string $kind, array $want): void {
    app(Settings::class)->set('billing.gst', true, 'test');
    foreach ([['advert', Split::ADVERT], [RewardRule::ANY, Split::ELSE]] as [$of, $shares]) {
        RewardRule::query()->create(['name' => $of, 'kind' => $of, 'part' => 'whole', 'status' => 'live', 'live_at' => now(), 'terms' => Terms::from(['shares' => $shares, 'release' => 'paid', 'days' => 14, 'check' => 'none'])->toArray()]);
    }
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $product = Product::query()->create(['kind' => Kind::from($kind), 'name' => 'Something', 'is_on' => true, 'rule' => []]);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::from($kind), 'status' => 'cart', 'total' => 10000, 'gst' => 909]);
    $bill->lines()->create(['product_id' => $product->id, 'words' => 'Something', 'amount' => 10000, 'full_amount' => 10000, 'rule' => []]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_x', 'amount_received' => 10000, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    $got = array_map(fn (int $level): int => (int) Reward::query()->where('user_id', $this->line[$level]->id)->sum('amount'), range(1, 6));
    expect($got)->toBe($want)->and((int) Reward::query()->sum('amount'))->toBe($want === [0, 0, 0, 0, 0, 0] ? 0 : 9091)->and(app(Books::class)->prove()['problems'])->toBe([]);
})->with(['credits' => ['credits', [650, 120, 80, 60, 50, 40]], 'early access' => ['early', [650, 120, 80, 60, 50, 40]], 'offers' => ['offers', [650, 120, 80, 60, 50, 40]], 'an advert has its own' => ['advert', [1300, 240, 160, 120, 100, 80]], 'a subscription has its own levels' => ['member', [0, 0, 0, 0, 0, 0]]]);

it('lets nobody earn from the admin fee of a 30 day account', function (): void {
    app(Settings::class)->set('billing.gst', true, 'test');
    $home = ($this->home)();
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $rule = ['campaign' => 'extended_sale', 'first' => 100, 'days' => 0, 'endsFree' => false, 'fee' => 5];
    $product = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Sale', 'is_on' => true, 'rule' => $rule]);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => 105000, 'gst' => 9545]);
    $bill->lines()->create(['product_id' => $product->id, 'subject_id' => $home->id, 'words' => 'Extended Sale', 'amount' => 105000, 'full_amount' => 105000, 'rule' => $rule]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_f', 'amount_received' => 105000, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    expect((int) Reward::query()->where('who', Who::Sharer)->sum('amount'))->toBe(40000)->and((int) Reward::query()->where('user_id', $this->line[1]->id)->sum('amount'))->toBe(6500)->and(app(Books::class)->prove()['problems'])->toBe([]);
});

it('lets a person look when the agent knew the buyer already', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    $ana = User::factory()->create();
    ($this->trail)([($this->did)($ana, 'lead:901', ['asked', 'bought'])]);
    $this->mock(LeadFacts::class, fn ($mock) => $mock->shouldReceive('knewBefore')->with(901, \Mockery::any())->andReturn(true)->getMock()->shouldIgnoreMissing());
    ($this->to)($home, Status::Sold);
    ($this->later)(14);
    expect(Reward::query()->where('user_id', $ana->id)->sole())->status->toBe('check')->flags->toContain('known');
});

it('pays out after 12 months, sold or not', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    $ana = User::factory()->create();
    ($this->trail)([($this->did)($ana, 'lead:901', ['asked'])]);
    $this->travel(364)->days();
    $this->artisan('rewards:run');
    expect(Reward::query()->where('who', Who::Sharer)->sole()->status)->toBe('waiting');
    $this->travel(2)->days();
    $this->artisan('rewards:run');
    $this->artisan('rewards:run');
    expect(Reward::query()->where('user_id', $ana->id)->exists())->toBeTrue();
});

it('moves a package some days ahead on a test server only', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    app(DayRate::class)->ahead(FeePlan::query()->sole(), 10);
    expect(($this->bonus)($home))->toBe(326);
    ($this->to)($home, Status::Sold);
    expect(Refund::query()->sole()->amount)->toBe(18500);
});

it('lets the owner who paid stop for good, and nobody else', function (): void {
    $home = ($this->home)();
    ($this->pay)($home);
    $grace = User::factory()->create();
    FeePlan::query()->sole()->update(['owner_id' => $grace->id, 'good_until' => today()->addYear()]);
    expect(fn () => app(PackageLife::class)->stop($this->owner, $home->id))->toThrow(ValidationException::class);
    app(PackageLife::class)->stop($grace, $home->id);
    expect(FeePlan::query()->sole()->status)->toBe('over')->and($home->refresh()->status)->toBe(Status::OffMarket)->and(Refund::query()->count())->toBe(0);
    expect(Reward::query()->where('who', Who::Sharer)->sole()->ready_on)->not->toBeNull();
    expect(fn () => app(PackageLife::class)->stop($grace, $home->id))->toThrow(ValidationException::class);
});

it('shows the whole bonus of an Extended Sale from the first day, and charges the second half when it sells sooner', function (): void {
    $home = ($this->home)();
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $rule = ['campaign' => 'extended_sale', 'first' => 50, 'endsFree' => false];
    $package = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Sale', 'is_on' => true, 'rule' => $rule]);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => 50000, 'gst' => 0]);
    $bill->lines()->create(['product_id' => $package->id, 'subject_id' => $home->id, 'words' => 'Extended Sale', 'amount' => 50000, 'full_amount' => 100000, 'rule' => $rule]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_x', 'amount_received' => 50000, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    expect(($this->sums)())->toBe(['introduction' => 5000, 'snb' => 20000, 'sre' => 25000])->and(($this->bonus)($home))->toBe(400);
    // A raise while the second half still has to come (31 December 2026: it was paid, and the SNB did not go up).
    $raise = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Boost, 'status' => 'cart', 'total' => 5000, 'gst' => 0]);
    $raise->lines()->create(['product_id' => null, 'subject_id' => $home->id, 'words' => 'SNB up', 'amount' => 5000, 'rule' => []]);
    app(Book::class)->settle($raise->id, ['id' => 'pi_y', 'amount_received' => 5000, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    expect(($this->bonus)($home))->toBeGreaterThan(400);
    ($this->later)(10);
    ($this->to)($home, Status::Sold);
    expect(app(DayRate::class)->coming($home->id))->toBe(0)->and(FeePlan::query()->sole()->status)->toBe('done')->and(FeePlan::query()->sole()->parts()->sole()->due_on->toDateString())->toBe(now('Australia/Melbourne')->toDateString())->and(Refund::query()->count())->toBe(0);
});

/**
 * The retest of Hitesh, to the cent: a home of $700,000 costs $1,000 with GST, six people above the payer,
 * and the percentages count from the price with GST. Whoever changes a number here changes what members were told.
 */
it('pays every scenario of the commission story to the cent', function (array $package, int $days, Status $end, array $people, array $want): void {
    app(Settings::class)->set('billing.gst', true, 'test');
    $home = ($this->home)();
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $product = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Package', 'is_on' => true, 'rule' => $package]);
    $now = $package['first'] === 50 ? 50000 : 100000;
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => $now, 'gst' => intdiv($now * 2 + 11, 22)]);
    $bill->lines()->create(['product_id' => $product->id, 'subject_id' => $home->id, 'words' => 'Package', 'amount' => $now, 'full_amount' => 100000, 'rule' => $package]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_1', 'amount_received' => $now, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    $steps = ['ask' => ['asked'], 'contract' => ['asked', 'contract'], 'buy' => ['asked', 'contract', 'bought'], 'offer' => ['asked', 'booked', 'came', 'offered', 'contract']];
    $sharers = [];
    $brought = [];
    foreach ($people as $at => $did) {
        $sharers[$at] = User::factory()->create(['name' => "Sharer {$at}"]);
        foreach (explode('+', $did) as $no => $one) {
            $brought[] = [$sharers[$at], "lead:{$at}0{$no}", $steps[$one]];
        }
    }
    // The people come in the last hour, so no point is older than a day.
    $end === Status::Sold || ($this->later)($days);
    $end === Status::Sold && $this->travel($days)->days();
    ($this->trail)(array_map(fn (array $one): Brought => ($this->did)(...$one), $brought));
    $this->artisan('rewards:run --all');
    ($this->to)($home, $end);
    // The second half of an Extended Sale is charged at once. A home that is taken off has a week to come back.
    $this->artisan('billing:run');
    foreach (Bill::query()->where('status', '<>', 'paid')->get() as $later) {
        app(Book::class)->settle($later->id, ['id' => "pi_{$later->id}", 'amount_received' => $later->total, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    }
    $this->travel(8)->days();
    $this->artisan('billing:packages');
    ($this->later)(14);
    $line = fn (int $id): int => (int) Reward::query()->where('user_id', $id)->whereIn('status', ['ready', 'waiting', 'check'])->sum(DB::raw('amount - back'));
    $got = ['back' => (int) Refund::query()->sum('amount') / 100, 'line' => array_map(fn (int $level): float => $line($this->line[$level]->id) / 100, range(1, 6)), 'snb' => array_map(fn (User $one): float => $line($one->id) / 100, $sharers), 'sre' => (int) Reward::query()->where('who', 'sre')->sum(DB::raw('amount - back')) / 100, 'pot' => (int) Reward::query()->where('who', 'sharer')->whereNull('user_id')->where('status', '<>', 'divided')->sum(DB::raw('amount - back')) / 100];
    expect($got)->toEqual($want)->and(app(Books::class)->prove()['problems'])->toBe([]);
})->with(function (): array {
    $day = ['campaign' => 'phased_release', 'first' => 100, 'open' => 50, 'days' => 25];
    $fast = ['campaign' => 'accelerated', 'first' => 100, 'open' => 50, 'days' => 25];
    $half = ['campaign' => 'extended_sale', 'first' => 50, 'endsFree' => false];
    $six = ['buy', 'contract', 'ask', 'ask', 'ask', 'ask'];

    return [
        'sold on day 0' => [$day, 0, Status::Sold, $six, ['back' => 500, 'line' => [32.5, 6, 4, 3, 2.5, 2], 'snb' => [132.69, 36.54, 7.69, 7.69, 7.69, 7.69], 'sre' => 204.55, 'pot' => 0]],
        'sold on day 1' => [$day, 1, Status::Sold, $six, ['back' => 462, 'line' => [34.97, 6.46, 4.3, 3.23, 2.69, 2.15], 'snb' => [142.78, 39.32, 8.27, 8.27, 8.28, 8.28], 'sre' => 220.09, 'pot' => 0]],
        'sold on day 10' => [$day, 10, Status::Sold, $six, ['back' => 185, 'line' => [52.97, 9.78, 6.52, 4.89, 4.08, 3.26], 'snb' => [216.3, 59.56, 12.53, 12.53, 12.54, 12.54], 'sre' => 333.41, 'pot' => 0]],
        'sold on day 25' => [$day, 25, Status::Sold, $six, ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [265.4, 73.08, 15.38, 15.38, 15.38, 15.38], 'sre' => 409.09, 'pot' => 0]],
        'sold on day 60' => [$day, 60, Status::Sold, $six, ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [265.4, 73.08, 15.38, 15.38, 15.38, 15.38], 'sre' => 409.09, 'pot' => 0]],
        'accelerated, day 10' => [$fast, 10, Status::Sold, $six, ['back' => 185, 'line' => [52.97, 9.78, 6.52, 4.89, 4.08, 3.26], 'snb' => [216.3, 59.56, 12.53, 12.53, 12.54, 12.54], 'sre' => 333.41, 'pot' => 0]],
        'withdrawn on day 10' => [$day, 10, Status::Withdrawn, $six, ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [265.4, 73.08, 15.38, 15.38, 15.38, 15.38], 'sre' => 409.09, 'pot' => 0]],
        'off market on day 10' => [$day, 10, Status::OffMarket, $six, ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [265.4, 73.08, 15.38, 15.38, 15.38, 15.38], 'sre' => 409.09, 'pot' => 0]],
        'extended, sold on day 10' => [$half, 10, Status::Sold, $six, ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [265.4, 73.08, 15.38, 15.38, 15.38, 15.38], 'sre' => 409.1, 'pot' => 0]],
        'extended, sold on day 40' => [$half, 40, Status::Sold, $six, ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [265.4, 73.08, 15.38, 15.38, 15.38, 15.38], 'sre' => 409.1, 'pot' => 0]],
        'three people' => [$day, 60, Status::Sold, ['buy', 'contract', 'ask'], ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [300, 82.6, 17.4], 'sre' => 409.09, 'pot' => 0]],
        'one person' => [$day, 60, Status::Sold, ['buy'], ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [400], 'sre' => 409.09, 'pot' => 0]],
        'one below 2 percent' => [$day, 60, Status::Sold, ['buy+offer+offer+offer', 'ask'], ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [400, 0], 'sre' => 409.09, 'pot' => 0]],
        'nobody' => [$day, 60, Status::Sold, [], ['back' => 0, 'line' => [65, 12, 8, 6, 5, 4], 'snb' => [], 'sre' => 409.09, 'pot' => 400]],
    ];
});

it('divides a Basic package as Wes said: 20% of the list side, and 60% of the social side', function (): void {
    app(Settings::class)->set('billing.gst', true, 'test');
    $home = ($this->home)();
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $product = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Basic', 'is_on' => true, 'rule' => $rule = ['campaign' => 'basic', 'first' => 100, 'split' => Campaign::SPLIT]]);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => 40000, 'gst' => 3636]);
    $bill->lines()->create(['product_id' => $product->id, 'subject_id' => $home->id, 'words' => 'Basic', 'amount' => 40000, 'full_amount' => 40000, 'rule' => $rule]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_1', 'amount_received' => 40000, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    // People see the bonus from the first day.
    expect(app(Engine::class)->bonusNow($home->id, true))->toBe(12000);
    $ana = User::factory()->create();
    ($this->trail)([($this->did)($ana, 'lead:900', ['asked', 'bought'])]);
    ($this->to)($home, Status::Sold);
    ($this->later)(15);
    $of = fn (int $id): float => (int) Reward::query()->where('user_id', $id)->sum(DB::raw('amount - back')) / 100;
    expect([array_map(fn (int $level): float => $of($this->line[$level]->id), range(1, 6)), $of($ana->id)])->toEqual([[26, 4.8, 3.2, 2.4, 2, 1.6], 120]);
});

it('divides a rental, and only a commercial one has a bonus for sharing', function (?int $social, string $kind, array $want): void {
    app(Settings::class)->set('billing.gst', true, 'test');
    $home = ($this->home)();
    $home->update(['is_rental' => true, 'price' => 500, 'kind' => $kind]);
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $rule = ['campaign' => 'extended_rent', 'first' => 100, 'days' => 0, 'endsFree' => false];
    $product = Product::query()->create(['kind' => Kind::Listing, 'name' => 'Extended Rent', 'is_on' => true, 'rule' => $rule]);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => 20000, 'gst' => 1818]);
    $bill->lines()->create(['product_id' => $product->id, 'subject_id' => $home->id, 'words' => 'Extended Rent', 'amount' => 20000, 'full_amount' => 20000, 'rule' => [...$rule, ...($social === null ? [] : ['social' => $social])]]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_1', 'amount_received' => 20000, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    $ana = User::factory()->create();
    ($this->trail)([($this->did)($ana, 'lead:900', ['asked', 'bought'])]);
    ($this->to)($home, Status::Let);
    ($this->later)(15);
    $of = fn (int $id): float => (int) Reward::query()->where('user_id', $id)->sum(DB::raw('amount - back')) / 100;
    expect([array_map(fn (int $level): float => $of($this->line[$level]->id), range(1, 6)), $of($ana->id)])->toEqual($want);
})->with(['a shop' => [null, 'commercial', [[13, 2.4, 1.6, 1.2, 1, 0.8], 80]], 'a home: 30% of the whole fee' => [null, 'residential', [[39, 7.2, 4.8, 3.6, 3, 2.4], 0]], 'a home with two parts' => [5000, 'residential', [[39, 7.2, 4.8, 3.6, 3, 2.4], 0]], 'no bonus' => [0, 'commercial', [[26, 4.8, 3.2, 2.4, 2, 1.6], 0]]]);

it('divides by the percentages of the package itself, and a later change never touches a paid home', function (): void {
    $split = ['admin' => 7000, 'levels' => [5000, 2000, 1000, 1000, 500, 500], 'social' => 4000, 'raise' => 6000];
    Product::query()->create(['kind' => Kind::Listing, 'name' => 'Phased Release', 'is_on' => true, 'rule' => $rule = ['campaign' => 'phased_release', 'first' => 100, 'open' => 50, 'days' => 25]]);
    $own = Product::query()->sole();
    $home = ($this->home)();
    $payer = Payer::query()->createOrFirst(['agency_id' => $this->agency->id], ['name' => 'Bay Realty', 'email' => 'bay@example.test']);
    $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $this->owner->id, 'agency_id' => $payer->agency_id, 'kind' => Kind::Listing, 'status' => 'cart', 'total' => 100000, 'gst' => 9091]);
    $bill->lines()->create(['product_id' => $own->id, 'subject_id' => $home->id, 'words' => 'Phased Release', 'amount' => 100000, 'full_amount' => 100000, 'rule' => [...$rule, 'split' => $split]]);
    app(Book::class)->settle($bill->id, ['id' => 'pi_own', 'amount_received' => $bill->total, 'currency' => 'aud', 'payment_method' => ['id' => 'pm', 'type' => 'card', 'card' => []]]);
    // $1,000: half is the introduction, and 30% of that half is for the line: 50, 20, 10, 10, 5 and 5%. Of the other half 60% is for who shared.
    $sum = fn (User $who): int => (int) Reward::query()->where('user_id', $who->id)->sum('amount');
    expect(array_map(fn (int $level): int => $sum($this->line[$level]), range(1, 6)))->toBe([7500, 3000, 1500, 1500, 750, 750])
        ->and((int) Reward::query()->where('who', 'sharer')->sum('amount'))->toBe(30000)->and((int) Reward::query()->sum('amount'))->toBe($bill->total - $bill->gst);
    $own->update(['rule' => [...$rule, 'split' => [...$split, 'social' => 9000]]]);
    ($this->to)($home, Status::Sold);
    $this->artisan('rewards:run --all');
    expect(Source::query()->whereNull('terms')->count())->toBe(0)->and((int) Reward::query()->where('who', 'sharer')->whereNull('parent_id')->sum('amount'))->toBe(30000)
        ->and(app(BonusPlan::class)->raise(9091, 10000, null, true, $home->id))->toBe(6000)->and(app(BonusPlan::class)->raise(9091, 10000, null, true))->toBe(5000);
});

it('says why nothing is here while the agency has not paid its monthly bill', function (): void {
    $home = ($this->home)();
    $sam = $this->line[1];
    $brought = [($this->did)($sam, 'lead:1', ['asked'])];
    $this->mock(ShareTrail::class, function ($mock) use ($brought, $home): void {
        $mock->shouldReceive('homes')->andReturn([$home->id]);
        $mock->shouldReceive('forHome')->andReturn($brought);
        $mock->shouldIgnoreMissing();
    });
    $this->mock(Receipts::class)->shouldReceive('notPaidYet')->andReturn([$home->id => 'Phased Release: 1 Bay Road, Geelong VIC 3220']);
    app(Features::class)->change('rewards.on', Audience::Everyone, 'test');
    $this->actingAs($sam)->get('/rewards')->assertOk()->assertInertia(fn ($page) => $page->has('coming', 1)->where('coming.0.state', 'Waits for the agency')->where('coming.0.about', '1 Bay Road, Geelong VIC 3220'));
});

it('puts the answer of Wes in place of a rule that a tester tried, once', function (): void {
    RewardRule::query()->where('kind', 'listing')->where('part', 'social')->get()->each(fn (RewardRule $one) => $one->update(['series' => $one->id, 'terms' => Terms::from([...$one->terms, 'credit' => 'buyer', 'raise' => null, 'top' => 5])->toArray()]));
    app(RewardsSamples::class)->add();
    $live = fn (): RewardRule => RewardRule::query()->where(['kind' => 'listing', 'part' => 'social', 'status' => 'live'])->sole();
    expect($live()->read()->credit)->toBe('top')->and($live()->read()->top)->toBe(50)->and($live()->read()->raise)->toBe(5000)->and(app(BonusPlan::class)->raise(9091, 10000, null, true))->toBe(5000);
    // What HQ changes after that stays.
    $live()->update(['terms' => Terms::from([...$live()->terms, 'top' => 7])->toArray()]);
    RewardRule::query()->create([...$live()->only(['name', 'kind', 'part', 'terms', 'series']), 'version' => 90, 'status' => 'ended', 'terms' => Terms::from([...$live()->terms, 'top' => 50])->toArray()]);
    app(RewardsSamples::class)->add();
    expect($live()->read()->top)->toBe(7)->and(RewardRule::query()->where('kind', RewardRule::ANY)->count())->toBe(1);
});
