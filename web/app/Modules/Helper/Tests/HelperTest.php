<?php

declare(strict_types=1);

namespace App\Modules\Helper\Tests;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Writer;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Payouts\Withdrawal;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Sellers\Seller;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Helper\Made;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-05-17 10:00', 'Australia/Melbourne'));
    Mail::fake();

    foreach (['module.helper', 'site.public', 'module.sellers', 'sharing.earn', 'rewards.on', 'leads.on', 'assistant.tools', 'billing.on', 'reports.on'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->say = null;
    $this->asked = [];
    $this->app->instance(Writer::class, new class($this) implements Writer
    {
        public function __construct(private object $test) {}

        public function isReady(): bool
        {
            return true;
        }

        public function write(string $rules, string $facts, int $words, array $pictures = []): ?array
        {
            $this->test->asked[] = $facts;

            return $this->test->say === null ? null : ['text' => $this->test->say, 'in' => 10, 'out' => 10];
        }
    });
    $this->make = function (string $name, Role $role, ?Agency $agency = null): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    $this->ask = fn (User $who, string $topic, bool $ai = false) => $this->actingAs($who)->postJson('/helper/make', ['topic' => $topic, 'ai' => $ai]);
    $this->mia = ($this->make)('Mia Chen', Role::Agent);
    $this->sell = fn (User $agent, array $with = []): Listing => Listing::query()->create(['agent_id' => $agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000, 'published_at' => now()->subDays(20), ...$with]);
});

describe('for a seller', function (): void {
    beforeEach(function (): void {
        $this->ann = ($this->make)('Ann Archer', Role::Seller);
        $this->home = ($this->sell)($this->mia);
        $this->other = ($this->sell)($this->mia, ['street_number' => '99']);
        Seller::query()->create(['listing_id' => $this->home->id, 'user_id' => $this->ann->id, 'email' => $this->ann->email, 'status' => 'active']);
    });

    it('answers only from their own home, and keeps names from the AI', function (): void {
        $this->actingAs($this->ann)->get('/helper')->assertInertia(fn ($page) => $page->has('topics', 3)->where('signs.0.key', "seller.{$this->home->id}.no-time")->where('signs.0.proof.1.1', '20'));
        ($this->ask)($this->ann, "seller.progress.{$this->home->id}")->assertOk()->assertJsonPath('byAi', false)->assertJson(fn ($json) => $json->where('text', fn (string $text): bool => str_contains($text, '1 Bay Road') && str_contains($text, '20 days') && ! str_contains($text, '99'))->etc());
        // Someone else's home is not there, whatever they type.
        ($this->ask)($this->ann, "seller.progress.{$this->other->id}")->assertNotFound();

        $this->say = "Hi Agent 1,\n\nWhen is the next open time?\n\nOwner 1";
        $letter = ($this->ask)($this->ann, "seller.message.{$this->home->id}", true)->assertJsonPath('byAi', true)->json('text');
        expect($letter)->toBe("Hi Mia,\n\nWhen is the next open time?\n\nAnn")->and(implode(' ', $this->asked))->not->toContain('Mia')->not->toContain('Ann')->not->toContain('99 Bay');
    });

    it('throws away an answer that makes up a number or says what a home is worth, and gives the credit back', function (string $bad): void {
        $before = app(AiDesk::class)->offer($this->ann, null)['left'];
        $this->say = $bad;
        $answer = ($this->ask)($this->ann, "seller.progress.{$this->home->id}", true)->assertJsonPath('byAi', false);
        expect($answer->json('text'))->toContain('20 days')->and($answer->json('problem'))->toContain('No credit was used')->and(app(AiDesk::class)->offer($this->ann, null)['left'])->toBe($before);
    })->with(['You had 57 people this week.', 'Your home is worth more than you think, it is probably worth $20.', 'We promise that it goes well.', 'It will sell soon.', 'Read more on www.example.test']);
});

it('explains rewards and picks homes, and never promises money', function (): void {
    $sam = ($this->make)('Sam Share', Role::Socialiser);
    $text = ($this->ask)($sam, 'reward.explain')->json('text');
    expect($text)->toContain('You have no reward yet')->toContain('nobody can say before');

    foreach (['You will earn a lot with this.', 'You could easily make money here.', 'Share more to earn more.', 'A good extra income.'] as $bad) {
        expect((new Made('x', 'y', never: Made::NO_EARNINGS))->isGood($bad))->toBeFalse();
    }

    expect((new Made('x', 'y', never: Made::NO_EARNINGS))->isGood('$12.50 is ready. The rest waits until 3 June.'))->toBeTrue();
    $this->say = 'You will earn more when you share.';
    ($this->ask)($sam, 'share.picks', true)->assertJsonPath('byAi', false);
});

it('shows an agency who has most of the people who wait, with the page that proves it', function (): void {
    $boss = User::factory()->create(['name' => 'Olive Owner']);
    $agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $boss->id]);
    $boss->forceFill(['last_role' => (string) app(People::class)->add($boss, Role::Agency, $agency, 'active')->id])->save();
    $tom = ($this->make)('Tom Reed', Role::Agent, $agency);
    ($this->make)('Eve Cole', Role::Agent, $agency);
    $home = ($this->sell)($tom, ['agency_id' => $agency->id, 'published_at' => now()->subDays(60), 'source' => 'eagle', 'external_id' => 'E1']);

    foreach (range(1, 4) as $n) {
        $lead = Lead::query()->create(['board' => "a:{$agency->id}", 'agent_id' => $tom->id, 'kind' => 'home', 'subject_id' => $home->id, 'moved_at' => now(), 'name' => "Buyer {$n}", 'email' => "b{$n}@example.test", 'about' => '1 Bay Road', 'agreed' => 'yes', 'stage_id' => app(Board::class)->stages("a:{$agency->id}")->firstOrFail()->id]);
        $lead->forceFill(['created_at' => now()->subHours(30 + $n)])->save();
    }

    $page = $this->actingAs($boss)->get('/helper')->assertOk();
    $signs = collect($page->inertiaProps('signs'));
    expect($signs->pluck('key')->all())->toContain('leads.late', "team.load.{$tom->id}", 'team.needing')->and($signs->first()['key'])->toBe('leads.late');

    // Each one opens a page that this person may read.
    foreach ($signs as $sign) {
        expect($sign['proof'])->not->toBe([]);
        expect([$sign['href'], $this->get($sign['href'])->status()])->toBe([$sign['href'], 200]);
    }

    $this->say = "Going well\n- Agent 1 has 4 leads.";
    ($this->ask)($boss, 'team.summary', true)->assertJsonPath('byAi', true);
    expect(end($this->asked))->not->toContain('Tom')->not->toContain('Eve');
    $this->actingAs($tom)->postJson('/helper/make', ['topic' => 'team.summary', 'ai' => false])->assertNotFound();

    // Put away, it stays away for a week.
    $this->actingAs($boss)->post('/helper/hide', ['key' => 'leads.late']);
    expect(collect($this->get('/helper')->inertiaProps('signs'))->pluck('key'))->not->toContain('leads.late');
    $this->travel(8)->days();
    expect(collect($this->get('/helper')->inertiaProps('signs'))->pluck('key'))->toContain('leads.late');
});

it('tells the owner on Monday, once, and nobody when it is off', function (): void {
    $boss = User::factory()->create(['name' => 'Olive Owner']);
    $agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $boss->id]);
    app(People::class)->add($boss, Role::Agency, $agency, 'active');
    ($this->sell)($boss, ['agency_id' => $agency->id, 'published_at' => now()->subDays(60)]);
    app(Settings::class)->set('helper.tell', false, 'test');
    $this->artisan('helper:clock');
    expect(DB::table('alerts')->where('user_id', $boss->id)->count())->toBe(0);
    app(Settings::class)->set('helper.tell', true, 'test');
    $this->artisan('helper:clock');
    $this->artisan('helper:clock');
    expect(DB::table('alerts')->where('user_id', $boss->id)->count())->toBe(1);
    $this->travel(1)->days();
    $this->artisan('helper:clock');
    expect(DB::table('alerts')->where('user_id', $boss->id)->count())->toBe(1);
});

describe('for SRE', function (): void {
    beforeEach(function (): void {
        $this->pay = function (User $who, int $net, string $status, string $mark): Withdrawal {
            return Withdrawal::query()->create(['user_id' => $who->id, 'request_id' => (string) Str::uuid(), 'status' => $status, 'gross' => $net, 'gst' => 0, 'gst_on_top' => false, 'held' => 0, 'net' => $net, 'paper' => 'none', 'bank_mark' => str_pad($mark, 64, '0'), 'from_at' => now(), 'to' => ['name' => 'x', 'bsb' => '063111', 'number' => '1', 'legal' => 'x', 'kind' => 'person', 'abn' => null, 'gst' => false, 'statement' => null, 'address' => ['street' => '', 'suburb' => '', 'state' => '', 'postcode' => '']]]);
        };
    });

    it('finds payments that are not like the others, and links to the person', function (): void {
        [$usual, $odd, $new] = [User::factory()->create(['name' => 'Una Usual']), User::factory()->create(['name' => 'Otto Odd']), User::factory()->create(['name' => 'Nia New'])];

        foreach ([$usual, $odd] as $at => $who) {
            foreach ([5000, 6000, 5500] as $net) {
                ($this->pay)($who, $net, 'paid', "m{$at}");
            }
        }

        ($this->pay)($usual, 7000, 'asked', 'm0');
        $big = ($this->pay)($odd, 60000, 'asked', 'm1');
        $first = ($this->pay)($new, 250000, 'asked', 'm2');
        $signs = collect($this->actingAs(staff())->get('/helper')->inertiaProps('signs'));
        expect($signs->pluck('key')->all())->toBe(["payout.{$big->id}.more", "payout.{$first->id}.first"])->and($signs[0]['proof'][1])->toBe(['Usual payment', '$55']);

        // Someone who may not see money hears nothing about it.
        $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => ['support']]))->get('/helper')->assertInertia(fn ($page) => $page->has('signs', 0));
        $this->artisan('helper:clock');
        $this->artisan('helper:clock');
        expect(DB::table('alerts')->where('title', 'like', 'Otto Odd%')->count())->toBe(User::query()->where('is_staff', true)->whereNull('staff_areas')->count());
    });

    it('sums up the day without names', function (): void {
        $this->say = 'Start with the late ones.';
        $this->actingAs(staff())->postJson('/helper/make', ['topic' => 'desk.summary', 'ai' => false])->assertOk()->assertJsonPath('byAi', false);
    });
});

it('stays closed when the switch is off, and for a buyer', function (): void {
    $ben = ($this->make)('Ben Buyer', Role::Buyer);
    $this->actingAs($ben)->get('/helper')->assertNotFound();
    app(Features::class)->change('module.helper', Audience::Off, 'test');
    $this->actingAs($this->mia)->get('/helper')->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('helperSigns', []));
});
