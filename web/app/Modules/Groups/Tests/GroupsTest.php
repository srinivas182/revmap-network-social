<?php

declare(strict_types=1);

namespace App\Modules\Groups\Tests;

use App\Models\User;
use App\Modules\Groups\Ask;
use App\Modules\Groups\Group;
use App\Modules\Groups\GroupAnswers;
use App\Modules\Groups\Person;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Listing;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Messages\LetterMail;
use App\Modules\Payouts\Profile;
use App\Modules\Payouts\Withdrawal;
use App\Modules\People\People;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Answers\Asker;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-10 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::preventStrayRequests();
    $register = ['Abn' => '53004085616', 'AbnStatus' => 'Active', 'EntityName' => 'Bay Surf Life Saving Club Inc', 'EntityTypeName' => 'Other Incorporated Entity', 'Gst' => ''];
    Http::fake(['abr.business.gov.au/*' => fn () => Http::response('callback('.json_encode($register).')')]);
    $this->mock(Credentials::class)->shouldReceive('for')->andReturnUsing(fn (string $service): ?array => $service === 'abn-lookup' ? ['guid' => 'g'] : null);
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['module.groups', 'module.sharing', 'sharing.earn', 'module.payouts', 'wallet.on', 'rewards.on', 'site.public'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->ann = User::factory()->create(['name' => 'Ann Archer', 'email' => 'ann@example.com']);
    $member = app(People::class)->add($this->ann, Role::Community, null, 'active');
    $member->checks()->create(['business_name' => 'Bay Surf Life Saving Club', 'abn' => '53004085616', 'status' => 'approved']);
    $this->bob = User::factory()->create(['name' => 'Bob Baker', 'email' => 'bob@example.com']);
    $this->sam = User::factory()->create(['name' => 'Sam Supporter']);
    $this->staff = User::factory()->create(['name' => 'Staff', 'is_staff' => true]);
    app(People::class)->add($this->staff, Role::Admin, null, 'active');
    $this->agent = User::factory()->create(['name' => 'Mia Chen']);
    app(People::class)->add($this->agent, Role::Agent, null, 'active');
    $this->home = Listing::query()->create(['agent_id' => $this->agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000, 'beds' => 3, 'published_at' => now()]);

    $this->live = function (): Group {
        $this->actingAs($this->ann)->get('/group')->assertOk();
        $group = Group::query()->sole();
        $this->post("/group/{$group->id}/page", ['name' => 'Bay Surf Club', 'cause' => 'We keep the beach safe and need a new rescue boat this year.', 'aim' => 'A new rescue boat', 'goal' => 20000, 'suburb' => 'Torquay'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post("/admin/groups/{$group->id}", ['ok' => true])->assertSessionHasNoErrors();

        return $group->refresh();
    };
    $this->second = function (Group $group): void {
        $this->actingAs($this->ann)->post("/group/{$group->id}/invite", ['email' => 'BOB@example.com'])->assertSessionHasNoErrors();
        $this->actingAs($this->bob)->post('/group/join/'.Person::query()->where('status', 'invited')->sole()->token)->assertSessionHasNoErrors();
    };
    $this->money = fn (Group $group, int $cents) => app(Ledger::class)->stand('correction:g', [new Balance(Account::Ready, $cents, $group->account_id, 'Shared homes'), new Balance(Account::Sre, -$cents)], 'correction', 'Shared homes');
    $this->bank = ['street' => '1 Beach Road', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'holder' => 'Bay Surf Life Saving Club', 'bsb' => '063-000', 'number' => '1234 5678', 'signed' => 'Ann Archer', 'agree' => true];
    $this->ad = fn (User $by, ?int $for = null): array => $this->actingAs($by)->postJson('/shares', ['path' => "/property/1-bay-road-geelong-vic-3220-{$this->home->id}", 'title' => '1 Bay Road', ...($for === null ? [] : ['for' => $for])])->assertOk()->json();
});

it('shows a page only after SRE checked the group and its words', function (): void {
    $this->actingAs($this->sam)->get('/group')->assertInertia(fn ($page) => $page->component('groups/none')->where('checked', false));
    $this->actingAs($this->ann)->get('/group')->assertInertia(fn ($page) => $page->component('groups/mine')->where('group.legal', 'Bay Surf Life Saving Club'));
    $group = Group::query()->sole();
    $this->get("/groups/{$group->slug()}")->assertNotFound();
    $this->post("/group/{$group->id}/page", ['name' => 'Bay Surf Club', 'cause' => 'short'])->assertSessionHasErrors('cause');
    $group = ($this->live)();
    $this->get("/groups/{$group->slug()}")->assertOk()->assertInertia(fn ($page) => $page->where('group.name', 'Bay Surf Club')->where('group.goal', 2000000)->where('group.raised', 0));
    $this->get('/groups')->assertInertia(fn ($page) => $page->has('groups', 1));
    // A change waits, and the page stays as it is.
    $this->actingAs($this->ann)->post("/group/{$group->id}/page", ['name' => 'Bay Surf Club', 'cause' => 'Something quite different that nobody at SRE has read.']);
    $this->get("/groups/{$group->slug()}")->assertInertia(fn ($page) => $page->where('group.cause', fn (string $words): bool => str_contains($words, 'rescue boat')));
    $this->actingAs($this->staff)->post("/admin/groups/{$group->id}", ['ok' => false])->assertSessionHasErrors('reason');
    $this->post("/admin/groups/{$group->id}/stop", ['stop' => true, 'reason' => 'Members complained'])->assertSessionHasNoErrors();
    $this->get("/groups/{$group->slug()}")->assertNotFound();
});

it('gives nobody a way into the account of a group', function (): void {
    $group = ($this->live)();
    $account = $group->account()->firstOrFail();
    expect($account->is_group)->toBeTrue()->and($account->password)->toBeNull();
    auth()->logout();
    Mail::fake();
    $this->post('/login', ['email' => $account->email]);
    Mail::assertNothingQueued();
    $this->actingAs($this->staff)->get('/admin/people')->assertInertia(fn ($page) => $page->where('people', fn ($people): bool => collect($people)->doesntContain('id', $account->id)));
});

it('counts what a supporter shares for the group, and says that it is an ad', function (): void {
    $group = ($this->live)();
    payingRule();
    $mine = ($this->ad)($this->sam);
    expect($mine['ad'])->toBe('Ad')->and($mine['groups'])->toBe([]);
    $this->post("/groups/{$group->id}/support", ['on' => true, 'shown' => true])->assertSessionHasNoErrors();
    $link = ($this->ad)($this->sam);
    expect($link['for'])->toBe($group->id)->and($link['ad'])->toBe('Ad. Supports Bay Surf Club')->and($link['link'])->not->toBe($mine['link']);
    // Another member of the same group has a link of their own.
    $this->actingAs($this->bob)->post("/groups/{$group->id}/support", ['on' => true]);
    expect(($this->ad)($this->bob)['link'])->not->toBe($link['link']);
    // One press goes back to sharing for themselves, and it is remembered.
    expect(($this->ad)($this->sam, 0)['link'])->toBe($mine['link'])->and(($this->ad)($this->sam)['for'])->toBeNull();
    // The page of the group itself always starts with the group, and leaves that choice alone.
    expect($this->postJson('/shares', ['path' => "/groups/{$group->slug()}", 'title' => 'Help'])->json('for'))->toBe($group->id)->and(($this->ad)($this->sam)['for'])->toBeNull();
    ($this->ad)($this->sam, $group->id);
    $this->get('/share/homes')->assertOk();
    expect(($this->ad)($this->sam)['for'])->toBe($group->id);
    ($this->ad)($this->sam, 0);

    auth()->logout();
    $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome')->get((string) parse_url($link['link'], PHP_URL_PATH))->assertRedirect()->assertCookie('sre_introducer', $group->account()->value('share_code'));
    $this->artisan('search:rebuild');
    expect(app(ShareTrail::class)->numbers($group->account_id)['people'])->toBe(1)->and(app(ShareTrail::class)->helpers($group->account_id)[$this->sam->id]['people'])->toBe(1);
    $this->get("/groups/{$group->slug()}")->assertInertia(fn ($page) => $page->where('supporters.total', 3)->where('supporters.names', ['Sam S.'])->has('homes', 1));
    app(Features::class)->change('rewards.on', Audience::Off, 'test');
    expect(($this->ad)($this->sam)['ad'])->toBeNull();
});

it('puts the ad line and the right link in every post, whatever the words', function (): void {
    $group = ($this->live)();
    $this->actingAs($this->sam)->post("/groups/{$group->id}/support", ['on' => true]);
    payingRule();
    $kit = $this->postJson("/share/{$this->home->id}", [])->assertOk()->json();
    expect($kit['ad'])->toContain('Bay Surf Club')->and($kit['texts'])->toHaveKeys(['facebook', 'instagram', 'text'])->and(json_encode($kit['texts']))->not->toMatch('/earn|reward/i');
    foreach ($kit['pictures'] as $shape => $address) {
        $picture = $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        expect(getimagesizefromstring((string) $picture->getContent())[0])->toBe(['square' => 1080, 'story' => 1080, 'wide' => 1200][$shape]);
    }
    $this->get("/shares/picture/{$this->home->id}?shape=square")->assertForbidden();
    $this->postJson("/share/{$this->home->id}/write", ['where' => 'facebook'])->assertOk()->assertJson(['byAi' => false]);
    $this->home->update(['status' => 'draft']);
    $this->postJson("/share/{$this->home->id}", [])->assertNotFound();
    $this->actingAs($this->staff)->put('/admin/settings/sharing.ad', ['value' => 'I love this home', 'reason' => 'Nicer'])->assertSessionHasErrors('value');
});

it('shows a new Socialiser homes to share at once', function (): void {
    $this->artisan('search:rebuild');
    $this->actingAs($this->sam)->get('/share/homes')->assertOk()->assertInertia(fn ($page) => $page->component('sharing/earn')->has('homes')->has('steps')->has('days', 28));
});

it('moves money only with two managers, and only to the group', function (): void {
    $group = ($this->live)();
    ($this->money)($group, 50000);
    $this->actingAs($this->ann)->post("/group/{$group->id}/bank", $this->bank)->assertSessionHasErrors('ask');
    ($this->second)($group);
    // An account of a person is refused, by its name and by its number.
    $this->actingAs($this->ann)->post("/group/{$group->id}/bank", [...$this->bank, 'holder' => 'Ann Archer'])->assertSessionHasErrors('holder');
    $this->actingAs($this->sam)->post('/payout/details', ['kind' => 'person', 'tax' => 'hobby', 'name' => 'Sam Supporter', 'street' => '2 Bay Road', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'holder' => 'Sam Supporter', 'bsb' => '063000', 'number' => '99999999', 'signed' => 'Sam Supporter', 'agree' => true])->assertSessionHasNoErrors();
    $this->actingAs($this->ann)->post("/group/{$group->id}/bank", [...$this->bank, 'number' => '99999999'])->assertSessionHasErrors('number');
    $this->post("/group/{$group->id}/bank", $this->bank)->assertSessionHasNoErrors();
    $ask = Ask::query()->sole();
    expect(json_encode(DB::table('group_requests')->get()))->not->toContain('12345678');
    $this->post("/group/{$group->id}/asks/{$ask->id}", ['ok' => true])->assertSessionHasErrors('ask');
    expect(fn () => DB::transaction(fn () => $ask->update(['status' => 'agreed', 'decided_by' => $this->ann->id])))->toThrow(QueryException::class);
    // Bob is new. He can agree after three days.
    $this->actingAs($this->bob)->post("/group/{$group->id}/asks/{$ask->id}", ['ok' => true])->assertSessionHasErrors('ask');
    $this->travel(4)->days();
    $this->post("/group/{$group->id}/asks/{$ask->id}", ['ok' => true])->assertSessionHasNoErrors();
    $profile = Profile::query()->where('user_id', $group->account_id)->sole();
    expect($profile->status)->toBe('waiting')->and($profile->abn)->toBe('53004085616');
    $this->actingAs($this->staff)->post("/admin/payouts/people/{$profile->id}", ['ok' => true])->assertSessionHasNoErrors();

    $this->actingAs($this->bob)->post("/group/{$group->id}/pay", ['amount' => 60000])->assertSessionHasErrors('amount');
    $this->post("/group/{$group->id}/pay", ['amount' => 30000])->assertSessionHasNoErrors();
    expect(Withdrawal::query()->count())->toBe(0);
    $pay = Ask::query()->where('kind', 'pay')->sole();
    $this->actingAs($this->sam)->post("/group/{$group->id}/asks/{$pay->id}", ['ok' => true])->assertNotFound();
    $this->actingAs($this->ann)->post("/group/{$group->id}/asks/{$pay->id}", ['ok' => true])->assertSessionHasNoErrors();
    $paid = Withdrawal::query()->sole();
    expect($paid->user_id)->toBe($group->account_id)->and($paid->to['name'])->toBe('Bay Surf Life Saving Club')->and(app(Ledger::class)->of($group->account_id))->toMatchArray(['ready' => 20000, 'leaving' => 30000])->and(app(Ledger::class)->earned($group->account_id))->toBe(50000);
    // Someone at SRE who manages the group may not touch its payment.
    $group->people()->create(['user_id' => $this->staff->id, 'role' => 'manager', 'status' => 'active', 'since' => now()]);
    Withdrawal::query()->update(['from_at' => now()->subDay()]);
    $this->actingAs($this->staff)->post('/admin/payouts/prepare', ['ids' => [$paid->id]])->assertSessionHasErrors('ids');
});

it('does not take one person with two accounts for two managers', function (): void {
    $group = ($this->live)();
    ($this->second)($group);
    $this->travel(4)->days();
    foreach ([$this->ann, $this->bob] as $one) {
        DB::table('share_devices')->insert(['user_id' => $one->id, 'visitor' => str_repeat('a', 64), 'created_at' => now()]);
    }
    $this->actingAs($this->ann)->post("/group/{$group->id}/bank", $this->bank)->assertSessionHasNoErrors();
    $ask = Ask::query()->sole();
    $this->actingAs($this->bob)->post("/group/{$group->id}/asks/{$ask->id}", ['ok' => true])->assertSessionHasErrors('ask');
    $this->post("/group/{$group->id}/asks/{$ask->id}", ['ok' => false, 'reason' => 'Not yet'])->assertSessionHasNoErrors();
    expect($ask->refresh()->status)->toBe('no')->and(Profile::query()->count())->toBe(0);
});

it('needs two managers to add or remove a third, and never leaves one alone', function (): void {
    $group = ($this->live)();
    ($this->second)($group);
    $this->travel(4)->days();
    $bob = Person::query()->where('user_id', $this->bob->id)->sole();
    $this->actingAs($this->ann)->delete("/group/{$group->id}/people/{$bob->id}")->assertSessionHasNoErrors();
    $this->actingAs($this->bob)->post("/group/{$group->id}/asks/".Ask::query()->sole()->id, ['ok' => true])->assertSessionHasErrors('ask');
    $this->actingAs($this->ann)->post("/group/{$group->id}/invite", ['email' => 'cat@example.com'])->assertSessionHasNoErrors();
    expect(Person::query()->where('status', 'invited')->count())->toBe(0);
    $this->actingAs($this->bob)->post("/group/{$group->id}/asks/".Ask::query()->where('kind', 'add')->sole()->id, ['ok' => true])->assertSessionHasNoErrors();
    $token = Person::query()->where('status', 'invited')->sole()->token;
    $this->actingAs($this->sam)->post("/group/join/{$token}")->assertForbidden();
    $this->actingAs($this->ann)->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->post('/account/close', ['sure' => true])->assertSessionHasErrors('sure');
});

it('tells the managers about money of the group, once each', function (): void {
    $group = ($this->live)();
    ($this->second)($group);
    Mail::fake();
    app(Messenger::class)->email((string) $group->account()->value('email'), new Letter('Your statement', 'Your statement', 'Bay', ['Ready'], button: 'Open', link: url('/wallet')));
    Mail::assertQueued(LetterMail::class, 2);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('bob@example.com') && $mail->letter->link === url('/group') && $mail->letter->firstName === 'Bob');
    app(Notifier::class)->tell($group->account()->firstOrFail(), new Alert(AlertKind::Reward, 'reward.1.ready', 'You earned $20', 'From a home', '/rewards'));
    expect(DB::table('alerts')->where('key', "group.{$group->account_id}.reward.1.ready")->pluck('link')->all())->toBe(['/group', '/group']);
});

it('answers a club that asks how it works, without a promise', function (): void {
    $answer = app(GroupAnswers::class)->look('Can our footy club raise money here?', new Asker);
    expect($answer?->text)->toContain('Two managers')->toContain('cannot say how much')->and(app(GroupAnswers::class)->look('Homes near a school in Lara', new Asker))->toBeNull();
});

it('puts live groups on the map, in the right state, and never one that waits for SRE', function (): void {
    $suburb = fn (string $name, string $state, string $postcode, float $lat, int $homes): array => ['slug' => str("{$name} {$state} {$postcode}")->slug()->toString(), 'name' => $name, 'state' => $state, 'postcode' => $postcode, 'lat' => $lat, 'lng' => 144.3, 'homes' => $homes];
    DB::table('place_suburbs')->insert([$suburb('Torquay', 'VIC', '3228', -38.3, 900), $suburb('Torquay', 'QLD', '4655', -25.2, 400), $suburb('Lara', 'VIC', '3212', -38.0, 300)]);
    $make = function (string $name, ?string $suburb, string $status = 'live'): void {
        $account = User::factory()->create();
        Group::query()->create(['account_id' => $account->id, 'legal_name' => "{$name} Inc", 'abn' => (string) (50000000000 + $account->id), 'name' => $name, 'status' => $status, 'page' => ['cause' => 'Something good', 'aim' => null, 'goal' => null, 'suburb' => $suburb, 'picture' => null]]);
    };
    $make('Surf Club', 'Torquay');
    $make('Football Club', 'torquay, VIC 3228');
    $make('Whale Watchers', 'Torquay QLD');
    $make('Waiting', 'Lara', 'draft');
    $make('Nowhere', 'Atlantis');
    $make('No place', null);
    $signs = collect($this->getJson('/groups/places')->assertOk()->json());
    expect($signs)->toHaveCount(2)->and($signs->firstWhere('lat', -38.3)['groups'])->toHaveCount(2)->and(array_column($signs->firstWhere('lat', -25.2)['groups'], 'name'))->toBe(['Whale Watchers']);
});
