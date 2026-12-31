<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Tests;

use App\Models\User;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Boosts\Early;
use App\Modules\Boosts\Invite;
use App\Modules\Boosts\Pass;
use App\Modules\Boosts\Phase;
use App\Modules\Boosts\Report;
use App\Modules\Boosts\Run;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
 * Wes, 30 December 2026: a campaign of 25 days in three steps. Agents and buyers agents first, then paid members and whom they invite, then everyone.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-04-26 10:00', 'Australia/Melbourne'));
    Mail::fake();
    Http::preventStrayRequests();
    $this->withoutMiddleware(EnsureRecentSignIn::class);

    foreach (['early.on', 'site.public', 'module.sharing', 'module.pulse', 'leads.on'] as $switch) {
        isset(app(Features::class)->definitions()[$switch]) && app(Features::class)->change($switch, Audience::Everyone, 'test');
    }

    $this->person = function (string $name, Role $role, ?Agency $agency = null, string $status = 'active'): User {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, $status)->id])->save();

        return $user;
    };
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]);
    $this->mia = ($this->person)('Mia Chen', Role::Agent, $this->agency);
    $this->tom = ($this->person)('Tom Other', Role::Agent);
    $this->bea = ($this->person)('Bea Finder', Role::BuyersAgent);
    $this->ben = ($this->person)('Ben Member', Role::Buyer);
    $this->eve = ($this->person)('Eve Member', Role::Buyer);
    $this->cat = ($this->person)('Cat Friend', Role::Buyer);

    foreach ([$this->ben, $this->eve] as $member) {
        Pass::query()->create(['user_id' => $member->id, 'ends_at' => now()->addDays(90)]);
    }

    $this->count = 0;
    $this->home = function (bool $isStep2 = false, string $suburb = 'Geelong'): Listing {
        $home = Listing::query()->create(['agent_id' => $this->mia->id, 'agency_id' => $this->agency->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'early_access', 'street_number' => (string) (++$this->count), 'street' => 'Secret Road', 'suburb' => $suburb, 'state' => 'VIC', 'postcode' => '3220', 'price' => 700000, 'beds' => 3, 'baths' => 1, 'headline' => 'Quiet', 'description' => 'A home', 'published_at' => now()]);
        app(Early::class)->follow($home->id, 'early_access');
        $isStep2 && Phase::query()->whereKey($home->id)->update(['agents_until' => now()->subMinute()]);

        return $home;
    };
    $this->sees = fn (User $who, Listing $home): bool => $this->actingAs($who)->followingRedirects()->get("/property/{$home->id}")->viewData('page')['component'] === 'site/property';
});

it('opens a home for agents first, then for members, then for everyone', function (): void {
    $home = ($this->home)();
    $late = ($this->person)('Una New', Role::Agent, null, 'pending');
    expect(($this->sees)($this->tom, $home))->toBeTrue()->and(($this->sees)($this->bea, $home))->toBeTrue()->and(($this->sees)($this->ben, $home))->toBeFalse()->and(($this->sees)($late, $home))->toBeFalse();
    $this->actingAs($this->ben)->get("/property/{$home->id}")->assertInertia(fn ($page) => $page->where('home.members', fn (string $day): bool => str_starts_with($day, '2027-05-01'))->where('home.beds', null));
    $this->get('/early')->assertInertia(fn ($page) => $page->has('homes', 0)->where('total', 0)->where('first', 1)->has('next')->where('areas.0.agents', 1)->where('areas.0.members', 0));
    $this->actingAs($this->bea)->get('/early')->assertInertia(fn ($page) => $page->where('isPro', true)->has('homes', 1)->where('homes.0.step', 'agents'));

    $this->travel(5)->days();
    $this->travel(1)->minutes();
    app(Early::class)->tick();
    expect(($this->sees)($this->ben, $home))->toBeTrue()->and(($this->sees)($this->cat, $home))->toBeFalse()->and(Run::query()->sole()->members_at)->not->toBeNull();
    $this->travel(7)->days();
    app(Early::class)->tick();
    app(Early::class)->follow($home->id, $home->refresh()->status->value);
    expect($home->status->value)->toBe('active')->and(($this->sees)($this->cat, $home))->toBeTrue()->and(app(Report::class)->areas()[0])->toMatchArray(['agents' => 0, 'members' => 0, 'open' => 1, 'sold' => 0, 'days' => null]);

    // Sold 20 days after the first day. A pause in between is not an end.
    $this->travel(8)->days();
    app(Early::class)->follow($home->id, 'off_market');
    app(Early::class)->follow($home->id, 'active');
    app(Early::class)->follow($home->id, 'sold');
    expect(app(Report::class)->areas()[0])->toMatchArray(['suburb' => 'Geelong', 'open' => 0, 'sold' => 1, 'days' => 20]);
});

it('lets the days change both ways, but never a day that has passed', function (): void {
    $home = ($this->home)();
    $plan = fn (int $agents, int $members) => $this->actingAs($this->mia)->putJson("/early/home/{$home->id}", ['agents' => $agents, 'days' => $members, 'soon' => 0]);
    $plan(4, 6)->assertOk()->assertJsonPath('phase.step', 'agents');
    // Longer again, up to the whole campaign.
    $plan(6, 8)->assertOk();
    $plan(20, 6)->assertJsonValidationErrors('days');
    $this->travel(3)->days();
    $plan(2, 8)->assertJsonValidationErrors('days');
    $plan(5, 7)->assertOk();
    // In step 2 the first step stays as it was.
    $this->travel(3)->days();
    $before = Phase::query()->sole()->agents_until->toDateString();
    $plan(1, 9)->assertOk()->assertJsonPath('phase.step', 'members');
    expect(Phase::query()->sole()->agents_until->toDateString())->toBe($before);
    $this->actingAs($this->tom)->putJson("/early/home/{$home->id}", ['agents' => 1, 'days' => 1, 'soon' => 0])->assertNotFound();
});

it('lets a member invite somebody to one home, and counts the first yes', function (): void {
    $home = ($this->home)();
    $ask = fn (User $by, Listing $to, string $email) => $this->actingAs($by)->postJson("/early/home/{$to->id}/friends", ['email' => $email]);
    // Not in step 1, and not by somebody without a membership.
    $ask($this->ben, $home, $this->cat->email)->assertNotFound();
    Phase::query()->update(['agents_until' => now()->subMinute()]);
    $ask($this->cat, $home, 'x@example.test')->assertNotFound();
    $ask($this->ben, $home, 'nope')->assertJsonValidationErrors('email');
    $ask($this->ben, $home, $this->ben->email)->assertJsonValidationErrors('email');
    $ask($this->ben, $home, strtoupper($this->cat->email))->assertOk()->assertJsonPath('left', 9);
    $ask($this->ben, $home, $this->cat->email)->assertJsonValidationErrors('email');
    $ask($this->eve, $home, $this->cat->email)->assertOk();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($this->cat->email) && ! str_contains(implode(' ', $mail->letter->lines), 'Secret Road'));

    // Eve was second to ask, and first to get a yes.
    $of = fn (User $by, Listing $for): string => '/early/in/'.Invite::query()->where(['invited_by' => $by->id, 'listing_id' => $for->id])->latest('id')->value('token');
    $this->actingAs($this->tom)->get($of($this->eve, $home))->assertInertia(fn ($page) => $page->component('boosts/not-yours'));
    $this->actingAs($this->cat)->withCredentials()->withCookie('sre_visitor', str_repeat('c', 40))->get($of($this->eve, $home))->assertRedirectContains('/s/');
    expect(($this->sees)($this->cat, $home))->toBeTrue();
    $this->actingAs($this->cat)->get($of($this->ben, $home))->assertRedirect("/property/{$home->id}");
    expect(Invite::query()->where('is_first', true)->sole()->invited_by)->toBe($this->eve->id);
    $this->actingAs($this->eve)->get('/early')->assertInertia(fn ($page) => $page->where('invites.0.state', 'first'));
    $this->actingAs($this->ben)->get('/early')->assertInertia(fn ($page) => $page->where('invites.0.state', 'second'));

    // Three homes from all members together, and the same home again is fine.
    foreach (range(1, 2) as $one) {
        $more = ($this->home)(true);
        $ask($one === 1 ? $this->ben : $this->eve, $more, $this->cat->email)->assertOk();
        $this->actingAs($this->cat)->get($of($one === 1 ? $this->ben : $this->eve, $more));
    }

    $fourth = ($this->home)(true);
    $ask($this->ben, $fourth, $this->cat->email)->assertJsonValidationErrors(['email' => 'This person has seen 3 homes as a guest']);
    // Invited before they had an account, so nobody could know.
    Invite::query()->create(['listing_id' => $fourth->id, 'invited_by' => $this->ben->id, 'email' => $this->cat->email, 'token' => str_repeat('t', 40)]);
    $this->actingAs($this->cat)->get('/early/in/'.str_repeat('t', 40))->assertRedirect('/early?full=1');
    expect(($this->sees)($this->cat, $fourth))->toBeFalse()->and(($this->sees)($this->cat, $home))->toBeTrue();
    // With a membership of their own they see all.
    Pass::query()->create(['user_id' => $this->cat->id, 'ends_at' => now()->addDays(30)]);
    expect(($this->sees)($this->cat, $fourth))->toBeTrue();
});

it('stops at ten invitations a day', function (): void {
    $home = ($this->home)(true);
    Invite::query()->insert(array_map(fn (int $at): array => ['listing_id' => $home->id, 'invited_by' => $this->ben->id, 'email' => "p{$at}@example.test", 'token' => str_pad((string) $at, 40, 'z'), 'created_at' => now(), 'updated_at' => now()], range(1, 10)));
    $this->actingAs($this->ben)->postJson("/early/home/{$home->id}/friends", ['email' => 'p11@example.test'])->assertJsonValidationErrors(['email' => '10 invitations a day']);
    $this->travel(1)->days();
    $this->postJson("/early/home/{$home->id}/friends", ['email' => 'p11@example.test'])->assertOk();
});

it('counts what people do in each step, by code and not by name', function (): void {
    $home = ($this->home)();
    $did = fn (User $who, string $kind) => $this->actingAs($who)->withHeader('User-Agent', 'Mozilla/5.0 Safari')->postJson("/pulse/{$home->id}", ['kind' => $kind])->assertNoContent();
    $did($this->bea, 'view');
    $did($this->bea, 'allphotos');
    $this->travel(5)->days();
    $this->travel(1)->hours();
    app(Early::class)->tick();
    $did($this->ben, 'view');
    $did($this->eve, 'view');
    $did($this->eve, 'offerstart');
    $answer = $this->actingAs($this->mia)->getJson("/early/home/{$home->id}")->assertOk()->assertJsonCount(2, 'steps')
        ->assertJsonPath('steps.0.key', 'agents')->assertJsonPath('steps.0.numbers.opened', 1)->assertJsonPath('steps.0.numbers.photos', 1)->assertJsonPath('steps.0.isNow', false)
        ->assertJsonPath('steps.1.key', 'members')->assertJsonPath('steps.1.numbers.opened', 2)->assertJsonPath('steps.1.numbers.started', 1)->assertJsonPath('steps.1.isNow', true);
    expect($answer->json('steps.1.numbers.people.0.code'))->toStartWith('M-')->and($answer->getContent())->not->toContain('Eve');
    $this->actingAs($this->bea)->getJson("/early/home/{$home->id}")->assertNotFound();
});

it('shows Coming soon only when the agent wants it, and only three things', function (): void {
    $home = ($this->home)();
    $this->actingAs($this->cat)->get('/early')->assertInertia(fn ($page) => $page->has('soon', 0));
    $this->putJson("/early/home/{$home->id}/soon", ['on' => true])->assertNotFound();
    $this->actingAs($this->mia)->putJson("/early/home/{$home->id}/soon", ['on' => true])->assertOk()->assertJsonPath('phase.teased', true);
    $this->actingAs($this->cat)->get('/early')->assertInertia(fn ($page) => $page->has('soon', 1)->where('soon.0', ['suburb' => 'Geelong', 'state' => 'VIC', 'beds' => 3, 'opens' => Phase::query()->sole()->early_until->toIso8601String()]))->assertDontSee('Secret Road');
    $this->get("/property/{$home->id}")->assertInertia(fn ($page) => $page->where('home.beds', 3))->assertDontSee('Secret Road');
});

it('shows Coming soon in the usual search too, and a member who may open the home gets the way in', function (): void {
    app(Features::class)->change('search.site', Audience::Everyone, 'test');
    $home = ($this->home)();
    $this->actingAs($this->cat)->get('/search')->assertInertia(fn ($page) => $page->has('soon', 0));
    Phase::query()->whereKey($home->id)->update(['is_teased' => true]);
    $this->get('/search')->assertInertia(fn ($page) => $page->has('soon', 1)->where('soon.0.id', null)->where('soon.0.beds', 3))->assertDontSee('Secret Road');
    $this->get('/search?market=rent')->assertInertia(fn ($page) => $page->has('soon', 0));
    // The agents see it first, so also a member waits.
    $this->actingAs($this->ben)->get('/search')->assertInertia(fn ($page) => $page->where('soon.0.id', null));
    Phase::query()->whereKey($home->id)->update(['agents_until' => now()->subMinute(), 'is_teased' => false]);
    $this->get('/search')->assertInertia(fn ($page) => $page->where('soon.0.id', $home->id));
    $this->actingAs($this->cat)->get('/search')->assertInertia(fn ($page) => $page->has('soon', 0));
});

it('writes the member number over photos only when HQ wants it, and never on a public home', function (): void {
    $home = ($this->home)();
    $mark = fn (User $who) => $this->actingAs($who)->followingRedirects()->get("/property/{$home->id}")->viewData('page')['props']['guest'];
    expect($mark($this->bea)['mark'])->toBeNull();
    app(Features::class)->change('early.mark', Audience::Everyone, 'test');
    expect($mark($this->bea)['mark'])->toStartWith('SRE member '.str_pad((string) $this->bea->id, 6, '0', STR_PAD_LEFT))->toContain('26 Apr 2027');
    $home->update(['status' => 'active']);
    expect($mark($this->bea))->toBeNull();
});

it('takes the days of both steps from the package page', function (): void {
    $home = ($this->home)();
    Phase::query()->delete();
    app(EarlyHomes::class)->plan([$home->id], 3, 4, 0, true);
    app(Early::class)->follow($home->id, 'early_access');
    $phase = Phase::query()->sole();
    expect($phase->agents_until->toDateString())->toBe('2027-04-29')->and($phase->early_until->toDateString())->toBe('2027-05-03')->and($phase->is_teased)->toBeTrue()->and(DB::table('home_phase_plans')->count())->toBe(0);
});
