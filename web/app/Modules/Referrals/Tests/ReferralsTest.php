<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\People\Agency;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Modules\Referrals\Desk;
use App\Modules\Referrals\Referral;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    foreach (['module.referrals', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }
    $this->mia = User::factory()->create(['name' => 'Mia Chen']);
    app(Memberships::class)->join($this->mia, Role::Socialiser);
    $boss = User::factory()->create(['name' => 'Olivia Hart']);
    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $boss->id]);
    $this->noah = User::factory()->create(['name' => 'Noah Reid']);
    $member = app(People::class)->add($this->noah, Role::Agent, $this->agency, 'active');
    $this->noah->forceFill(['last_role' => (string) $member->id])->save();
    $this->hq = User::factory()->create(['is_staff' => true, 'staff_areas' => null]);
    $this->send = fn (array $with = []) => $this->actingAs($this->mia)->post('/refer', ['kind' => 'seller', 'name' => 'Grace Ward', 'phone' => '0400 557 100', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'agree' => true, 'agreement' => Desk::agreement('Social Real Estate'), ...$with]);
    $this->alerts = fn (User $user): array => DB::table('alerts')->where('user_id', $user->id)->orderBy('id')->pluck('title')->all();
});

it('sends a buyer to the chosen agent at once', function (): void {
    expect($this->actingAs($this->mia)->getJson('/refer/agents?q=noah')->assertOk()->json('0.agreement'))->toBe(Desk::agreement('Noah Reid'));
    ($this->send)(['kind' => 'buyer', 'suburb' => null])->assertSessionHasErrors('agent');
    ($this->send)(['kind' => 'buyer', 'agent' => $this->noah->id, 'agreement' => Desk::agreement('Noah Reid')])->assertSessionHasNoErrors();

    $one = Referral::query()->sole();
    $lead = Lead::query()->sole();
    expect($one->step)->toBe('working')->and($one->lead_id)->toBe($lead->id)->and($lead->board)->toBe("a:{$this->agency->id}")->and($lead->agent_id)->toBe($this->noah->id)->and($lead->agreed)->toContain('is happy to be called');
    expect(($this->alerts)($this->noah))->toBe(['New lead: Grace Ward']);
    $this->actingAs($this->noah)->get("/leads/{$lead->id}")->assertOk();
});

it('sends a seller to SRE first, then to an agent who says yes', function (): void {
    ($this->send)(['agree' => false])->assertSessionHasErrors('agree');
    ($this->send)(['phone' => null])->assertSessionHasErrors('email');
    ($this->send)()->assertSessionHasNoErrors();
    ($this->send)()->assertSessionHasErrors(['name' => 'You sent this person already. You find them in the list below.']);
    $one = Referral::query()->sole();
    expect($one->step)->toBe('new')->and(Lead::query()->count())->toBe(0);

    $this->actingAs($this->hq)->get('/admin/referrals')->assertOk()->assertInertia(fn ($page) => $page->where('byStep.new', 1)->where('rows.0.name', 'Grace Ward'));
    $this->get('/admin/work')->assertSee('Grace Ward');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->mia->id])->assertSessionHasErrors('agent');
    $this->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->noah->id])->assertSessionHasNoErrors();

    // Before a yes: a first name and a suburb, no more.
    $page = $this->actingAs($this->noah)->get('/refer')->assertOk();
    expect($page->inertiaProps('mine.0.name'))->toBe('Grace')->and(json_encode($page->inertiaProps('mine')))->not->toContain('Ward')->not->toContain('0400');
    $this->put("/refer/{$one->id}/answer", ['yes' => false]);
    expect($one->refresh()->step)->toBe('new')->and($one->agent_id)->toBeNull();

    $this->actingAs($this->hq)->put("/admin/referrals/{$one->id}/offer", ['agent' => $this->noah->id]);
    $this->actingAs($this->mia)->put("/refer/{$one->id}/answer", ['yes' => true])->assertNotFound();
    $this->actingAs($this->noah)->put("/refer/{$one->id}/answer", ['yes' => true])->assertRedirect('/leads/'.Lead::query()->sole()->id);
    expect($one->refresh()->step)->toBe('working')->and(($this->alerts)($this->mia))->toBe(['Grace Ward has an agent now']);
});

it('follows the home until it is sold, and opens again when the sale falls through', function (): void {
    ($this->send)();
    $one = Referral::query()->sole();
    app(Desk::class)->offer($one, $this->noah->id, $this->hq);
    app(Desk::class)->answer($one, $this->noah, true);
    $home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'price' => 900000, 'agent_id' => $this->noah->id, 'agency_id' => $this->agency->id, 'headline' => 'A', 'description' => 'B', 'beds' => 3, 'baths' => 1], $this->noah);
    $theirs = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'status' => 'active', 'street' => 'Bay Rd', 'suburb' => 'Torquay', 'state' => 'VIC', 'postcode' => '3228', 'agent_id' => $this->mia->id], $this->mia);
    $this->actingAs($this->noah)->put("/refer/{$one->id}/home", ['home' => $theirs->id])->assertNotFound();
    $this->put("/refer/{$one->id}/home", ['home' => $home->id])->assertSessionHasNoErrors();
    expect($one->refresh()->step)->toBe('listed');
    app(Listings::class)->save($home, ['status' => 'sold', 'sold_price' => 910000], $this->noah);
    expect($one->refresh()->step)->toBe('won')->and($one->ended_at)->not->toBeNull();
    app(Listings::class)->save($home, ['status' => 'active'], $this->noah);
    expect($one->refresh()->step)->toBe('listed')->and($one->ended_at)->toBeNull();
});

it('closes one with a reason, and forgets the details after a year', function (): void {
    ($this->send)();
    $one = Referral::query()->sole();
    $this->actingAs($this->mia)->put("/admin/referrals/{$one->id}/end", ['won' => false, 'why' => 'x'])->assertNotFound();
    $this->actingAs($this->hq)->put("/admin/referrals/{$one->id}/end", ['won' => false, 'why' => ''])->assertSessionHasErrors('why');
    $this->put("/admin/referrals/{$one->id}/end", ['won' => false, 'why' => 'They keep the home'])->assertSessionHasNoErrors();
    $this->actingAs($this->mia)->get('/refer')->assertInertia(fn ($page) => $page->where('sent.0.why', 'They keep the home'));
    $this->travel(13)->months();
    $this->artisan('referrals:forget')->assertSuccessful();
    expect($one->refresh()->name)->toBe('Someone')->and($one->phone)->toBeNull();
});
