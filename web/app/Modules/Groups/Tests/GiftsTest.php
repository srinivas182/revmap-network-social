<?php

declare(strict_types=1);

namespace App\Modules\Groups\Tests;

use App\Models\User;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Groups\Contracts\HomeGifts;
use App\Modules\Groups\Gift;
use App\Modules\Groups\Gifts;
use App\Modules\Groups\Group;
use App\Modules\Groups\Person;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\People;
use App\Modules\Rewards\Contracts\GivenAway;
use App\Modules\Sellers\Seller;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-14 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(null);
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['module.groups', 'groups.gifts', 'module.sellers', 'wallet.on', 'site.public'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    app(Settings::class)->set('groups.gift-advice', 'Sample Lawyers, 3 March 2027', 'test');
    $this->ann = User::factory()->create(['name' => 'Ann Archer']);
    app(People::class)->add($this->ann, Role::Seller, null, 'active');
    $this->staff = User::factory()->create(['name' => 'Sue Staff', 'is_staff' => true]);
    app(People::class)->add($this->staff, Role::Admin, null, 'active');
    $agent = User::factory()->create(['name' => 'Mia Chen']);
    app(People::class)->add($agent, Role::Agent, null, 'active');
    $this->home = Listing::query()->create(['agent_id' => $agent->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 480000, 'published_at' => now()]);
    Seller::query()->create(['listing_id' => $this->home->id, 'user_id' => $this->ann->id, 'email' => $this->ann->email, 'status' => 'active']);
    $account = User::factory()->create(['name' => 'Bay Surf Club', 'is_group' => true]);
    $this->club = Group::query()->create(['account_id' => $account->id, 'legal_name' => 'Bay Surf Life Saving Club Inc', 'abn' => '53004085616', 'name' => 'Bay Surf Club', 'status' => 'live', 'live_at' => now(), 'page' => ['cause' => 'A new rescue boat.', 'aim' => null, 'goal' => null, 'suburb' => 'Torquay', 'picture' => null]]);
    $this->pick = fn (string $shows = 'total') => $this->actingAs($this->ann)->postJson("/sell/homes/{$this->home->id}/gift", ['group' => $this->club->id, 'shows' => $shows]);
    // What came in for the home, and what of it goes to people who shared.
    $this->paid = function (int $cents, int $away = 0): void {
        $this->mock(Receipts::class)->shouldReceive('forHome')->andReturn($cents);
        $this->mock(GivenAway::class)->shouldReceive('forHome')->andReturn($away);
    };
    $this->to = function (string $status): void {
        $this->home->refresh()->update(['status' => $status]);
        app(Gifts::class)->moved($this->home->id, $status);
    };
    $this->says = fn (): ?array => app(HomeGifts::class)->of($this->home->id);
});

it('gives a group its sum when the sale is sure and paid, and shows only what the ledger holds', function (): void {
    ($this->pick)()->assertOk()->assertJsonPath('gift.name', 'Bay Surf Club')->assertJsonPath('cents', 5000);
    expect(($this->says)())->toMatchArray(['name' => 'Bay Surf Club', 'raised' => 0, 'cents' => 5000, 'status' => 'chosen']);
    // The sum changes later. This home keeps what its seller saw.
    app(Settings::class)->set('groups.gift', 10, 'test');
    ($this->to)('sold');
    $ledger = app(Ledger::class);
    expect($ledger->of($this->club->account_id)['pending'])->toBe(5000)->and($ledger->earned($this->club->account_id))->toBe(0)->and(($this->says)()['status'])->toBe('pending');

    ($this->paid)(200000);
    expect(app(Gifts::class)->run())->toBe(0);
    $this->travel(15)->days();
    expect(app(Gifts::class)->run())->toBe(1)->and(app(Gifts::class)->run())->toBe(0);
    expect($ledger->earned($this->club->account_id))->toBe(5000)->and($ledger->of($this->club->account_id)['pending'])->toBe(0)
        ->and(($this->says)())->toMatchArray(['raised' => 5000, 'cents' => 5000, 'status' => 'given']);
    expect($ledger->recent($this->club->account_id)[0]['words'])->toContain('Geelong')->not->toContain('Bay Road');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->ann->email) && str_contains($mail->letter->subject, '$50'));
    $this->artisan('ledger:prove')->assertSuccessful();
    // After that nobody can move it to another group.
    ($this->pick)()->assertJsonValidationErrors('group');
});

it('takes the pending sum away when the sale does not go through', function (): void {
    ($this->pick)()->assertOk();
    ($this->to)('sold');
    ($this->to)('active');
    expect(app(Ledger::class)->of($this->club->account_id)['pending'])->toBe(0)->and(Gift::query()->sole()->status)->toBe('chosen');
    ($this->paid)(200000);
    $this->travel(30)->days();
    expect(app(Gifts::class)->run())->toBe(0);
});

it('never gives more than a part of what SRE keeps, and nothing when no money came in', function (): void {
    ($this->pick)()->assertOk();
    ($this->to)('sold');
    ($this->paid)(20000, 10000);
    $this->travel(15)->days();
    app(Gifts::class)->run();
    expect(Gift::query()->sole()->given)->toBe(2500);

    Gift::query()->delete();
    $this->home->update(['status' => 'active']);
    ($this->pick)()->assertOk();
    ($this->to)('sold');
    ($this->paid)(0);
    $this->travel(20)->days();
    expect(app(Gifts::class)->run())->toBe(0);
    $this->travel(45)->days();
    expect(app(Gifts::class)->run())->toBe(1)->and(Gift::query()->sole()->status)->toBe('none')->and(($this->says)())->toBeNull();
});

it('says on the page only what the seller allows and what is true', function (): void {
    ($this->pick)('name')->assertOk();
    expect(($this->says)()['raised'])->toBeNull();
    ($this->pick)('private')->assertOk();
    expect(($this->says)())->toBeNull();
    ($this->pick)()->assertOk();
    $this->club->update(['status' => 'stopped']);
    expect(($this->says)())->toBeNull();
    $this->club->update(['status' => 'live']);
    // Off, or without a lawyer: no home promises anything. A promise that was made is kept later.
    app(Features::class)->change('groups.gifts', Audience::Off, 'test');
    expect(($this->says)())->toBeNull();
    ($this->to)('sold');
    ($this->paid)(200000);
    $this->travel(20)->days();
    expect(app(Gifts::class)->run())->toBe(0);
    app(Features::class)->change('groups.gifts', Audience::Everyone, 'test');
    expect(app(Gifts::class)->run())->toBe(1);
});

it('lets only the seller choose, and never a home with a sum of zero say that it helps', function (): void {
    $other = User::factory()->create();
    app(People::class)->add($other, Role::Seller, null, 'active');
    $this->actingAs($other)->getJson("/sell/homes/{$this->home->id}/gift")->assertNotFound();
    $this->postJson("/sell/homes/{$this->home->id}/gift", ['group' => $this->club->id, 'shows' => 'total'])->assertNotFound();
    app(Settings::class)->set('groups.gift', 0, 'test');
    ($this->pick)()->assertOk();
    expect(($this->says)())->toBeNull();
    ($this->to)('sold');
    expect(Gift::query()->sole()->status)->toBe('chosen');
    $this->postJson("/sell/homes/{$this->home->id}/gift", ['group' => null, 'shows' => 'total'])->assertOk()->assertJsonPath('gift', null);
});

it('uses the own sum of a package, and never makes a promise smaller', function (): void {
    ($this->pick)()->assertOk();
    $this->mock(Packages::class, function ($mock): void {
        $mock->shouldReceive('gift')->with('7')->andReturn(20000);
        $mock->shouldReceive('gift')->with('8')->andReturn(1000);
    });
    app(Gifts::class)->bought($this->home->id, '7');
    expect(Gift::query()->sole()->promised)->toBe(20000);
    app(Gifts::class)->bought($this->home->id, '8');
    expect(Gift::query()->sole()->promised)->toBe(20000);
});

it('lets SRE add a charity that stays hidden until two of its managers say yes', function (): void {
    $input = ['legal' => 'Hope Kitchen Ltd', 'abn' => '51 824 753 556', 'name' => 'Hope Kitchen', 'cause' => 'We cook warm meals for people who sleep outside.', 'give' => 'https://hope.example/give', 'first' => 'a@hope.example', 'second' => 'a@hope.example'];
    $this->actingAs($this->ann)->post('/admin/groups', $input)->assertNotFound();
    $this->actingAs($this->staff)->post('/admin/groups', $input)->assertSessionHasErrors('second');
    $this->post('/admin/groups', [...$input, 'second' => 'b@hope.example'])->assertSessionHasNoErrors();
    $group = Group::query()->latest('id')->firstOrFail();
    expect($group->isLive())->toBeFalse()->and(Person::query()->where('group_id', $group->id)->count())->toBe(2);
    $this->get("/groups/{$group->slug()}")->assertNotFound();

    $join = function (string $email) use ($group): User {
        $one = User::factory()->create(['email' => $email]);
        $this->actingAs($one)->post('/group/join/'.Person::query()->where(['group_id' => $group->id, 'email' => $email])->value('token'))->assertSessionHasNoErrors();

        return $one;
    };
    $page = ['name' => 'Hope Kitchen', 'cause' => $input['cause'], 'give' => $input['give']];
    $this->actingAs($join('a@hope.example'))->post("/group/{$group->id}/page", $page)->assertSessionHasNoErrors();
    $this->actingAs($this->staff)->post("/admin/groups/{$group->id}", ['ok' => true])->assertSessionHasErrors('reason');
    $join('b@hope.example');
    $this->actingAs($this->staff)->post("/admin/groups/{$group->id}", ['ok' => true])->assertSessionHasNoErrors();
    $this->get("/groups/{$group->refresh()->slug()}")->assertInertia(fn ($page) => $page->where('group.give', 'https://hope.example/give'));
    $this->get('/admin/groups/gifts')->assertOk();
});
