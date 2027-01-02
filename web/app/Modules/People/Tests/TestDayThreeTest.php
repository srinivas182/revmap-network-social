<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\People\Agency;
use App\Modules\People\AgencyRequest;
use App\Modules\People\AgencyRequests;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// What the testers found, and what the owner decided, on 29 December 2026.

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->boss = User::factory()->create(['name' => 'Olivia Owner']);
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => $this->boss->id, 'abn' => '51824753556']);
    $this->boss->forceFill(['last_role' => (string) app(People::class)->add($this->boss, Role::Agency, $this->agency, 'active')->id])->save();
    $this->noah = User::factory()->create(['name' => 'Noah Reid']);
    $this->role = app(People::class)->add($this->noah, Role::Agent, null, 'todo');
    $this->noah->forceFill(['last_role' => (string) $this->role->id])->save();
    $this->papers = ['abn' => '51 824 753 556', 'works_in' => ['residential'], 'licence_number' => '012345', 'licence_state' => 'VIC', 'licence_expires_on' => now()->addYear()->toDateString(), 'register_link' => 'https://www.consumer.vic.gov.au/businesses/licensed-businesses/estate-agents/public-register', 'portal_link' => 'https://www.realestate.com.au/agent/noah-reid-12345', 'website_link' => 'https://www.bayrealty.com.au/team/noah', 'licence' => UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf')];
});

it('opens the role of an agent with the yes of the agency, and not before', function (): void {
    $this->actingAs($this->noah)->get('/dashboard')->assertRedirect("/checks/{$this->role->id}");
    $this->post("/checks/{$this->role->id}", $this->papers)->assertSessionHasErrors('agency');
    $this->post("/checks/{$this->role->id}/agency", ['agency' => $this->agency->id])->assertSessionHasNoErrors();
    $this->post("/checks/{$this->role->id}", $this->papers)->assertSessionHasNoErrors()->assertRedirect("/checks/{$this->role->id}");
    $this->get('/dashboard')->assertRedirect("/checks/{$this->role->id}");

    $this->actingAs(staff())->get('/admin/approvals')->assertInertia(fn ($page) => $page->where('waiting.0.asks', 'Bay Realty'));
    app(AgencyRequests::class)->decide($this->agency->id, AgencyRequest::query()->sole()->id, true, $this->boss);

    $this->actingAs($this->noah->refresh())->get('/dashboard')->assertOk();
    expect(Membership::query()->where('user_id', $this->noah->id)->where(['role' => 'agent', 'status' => 'active', 'agency_id' => $this->agency->id])->exists())->toBeTrue();
});

it('lets an agent join alone when HQ switches the rule off', function (): void {
    app(Settings::class)->set('people.through-agency', false, 'test');
    $this->actingAs($this->noah)->post("/checks/{$this->role->id}", $this->papers)->assertSessionHasNoErrors();
    expect($this->role->refresh()->status)->toBe('waiting');
});

it('opens the dashboard before the yes when HQ wants that', function (): void {
    app(Settings::class)->set('people.closed-until-yes', false, 'test');
    $this->actingAs($this->noah)->get('/dashboard')->assertOk();
});

it('takes enquiries from members only, when HQ wants that', function (): void {
    foreach (['leads.on', 'site.public'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $mia = User::factory()->create(['name' => 'Mia Chen']);
    app(People::class)->add($mia, Role::Agent, $this->agency, 'active');
    $home = Listing::query()->create(['agency_id' => $this->agency->id, 'agent_id' => $mia->id, 'kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000]);
    $words = ['name' => 'Ben Buyer', 'email' => 'ben@example.test', 'message' => 'Is the shed included?', 'wants' => [], 'agree' => true];
    $agreement = $this->getJson("/ask/home/{$home->id}")->assertJsonMissing(['members' => true])->json('agreement');

    app(Settings::class)->set('leads.members-only', true, 'test');
    $this->getJson("/ask/home/{$home->id}")->assertOk()->assertJsonPath('members', true);
    $this->postJson("/ask/home/{$home->id}", [...$words, 'agreement' => $agreement])->assertForbidden();
    $this->actingAs(User::factory()->create())->postJson("/ask/home/{$home->id}", [...$words, 'agreement' => $agreement])->assertOk();
    expect(Lead::query()->count())->toBe(1);
});
