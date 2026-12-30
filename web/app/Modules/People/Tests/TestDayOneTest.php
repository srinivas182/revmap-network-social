<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Agency;
use App\Modules\People\AgencyRequest;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Modules\People\PeopleOverview;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use App\Platform\Support\PhoneNumber;
use Illuminate\Support\Facades\Mail;

// What the testers found on the first test day.

beforeEach(function (): void {
    Mail::fake();
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->agent = User::factory()->create(['name' => 'Noah Reid']);
    $this->role = app(People::class)->add($this->agent, Role::Agent, null, 'active');
    $this->agent->forceFill(['last_role' => (string) $this->role->id])->save();
    $this->pause = fn (string $do, ?Membership $role = null) => $this->actingAs(staff())->post('/admin/people/roles/'.($role ?? $this->role)->id, ['do' => $do, 'reason' => 'Testing the pause'])->assertSessionHasNoErrors();
});

it('stops a role that SRE paused, and opens it again', function (): void {
    $this->actingAs($this->agent)->get('/listings')->assertOk();
    ($this->pause)('pause');
    expect($this->role->refresh()->status)->toBe('stopped');

    $this->actingAs($this->agent)->get('/listings')->assertRedirect('/roles');
    $this->post('/listings', ['kind' => 'residential', 'is_rental' => false, 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220'])->assertRedirect('/roles');
    $this->getJson('/listings')->assertForbidden()->assertJsonPath('code', 'role-paused');
    $this->get('/dashboard')->assertRedirect('/roles');
    $this->get('/roles')->assertOk();
    $this->post("/checks/{$this->role->id}")->assertForbidden();

    ($this->pause)('open');
    $this->actingAs($this->agent)->get('/listings')->assertOk();
});

it('goes on with the other role when one is paused', function (): void {
    $buyer = app(People::class)->add($this->agent, Role::Buyer);
    ($this->pause)('pause');
    $this->actingAs($this->agent)->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->where('myRole.id', (string) $buyer->id));
    $this->get('/listings')->assertNotFound();
    $this->post('/roles/switch', ['id' => (string) $this->role->id])->assertSessionHasErrors('id');
});

it('keeps an agent at work while a new licence is on its way', function (): void {
    $this->role->update(['status' => 'paused', 'approved_at' => now()]);
    $this->actingAs($this->agent)->get('/listings')->assertOk();
});

it('says what was done, and shows whom someone introduced', function (): void {
    $friend = User::factory()->create(['name' => 'Faye Friend']);
    $friend->forceFill(['introduced_by' => $this->agent->id])->save();
    $this->actingAs(staff())->get("/admin/people/{$this->agent->id}")->assertInertia(fn ($page) => $page->where('person.introduced', 1)->where('person.brought.0.name', 'Faye Friend'));
    $this->post("/admin/people/{$this->agent->id}", ['do' => 'sign-out', 'reason' => 'They asked for it'])->assertSessionHas('message', 'Noah was not signed in anywhere.');
});

it('counts the same people on the dashboard and under People', function (): void {
    $staff = staff();
    User::factory()->create()->forceFill(['is_group' => true])->save();
    $total = $this->actingAs($staff)->get('/admin/people')->inertiaProps('total');
    $leaves = User::factory()->create(['name' => 'Lea Leaves']);
    $leaves->forceFill(['closes_at' => now()->addDays(30)])->save();
    $this->get('/admin/people?closed=1')->assertInertia(fn ($page) => $page->where('closing', 1)->has('people', 1)->where('people.0.name', 'Lea Leaves'));
    $leaves->delete();
    expect(app(PeopleOverview::class)->kpis()[0]->value)->toBe((string) $total);
});

it('lets an agent ask an agency, and the owner decides', function (): void {
    $owner = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Sample Realty', 'owner_id' => $owner->id]);
    $lead = app(People::class)->add($owner, Role::Agency, $agency, 'active');
    $owner->forceFill(['last_role' => (string) $lead->id])->save();
    Agency::query()->create(['name' => 'Sample Closed', 'owner_id' => $owner->id]);

    $this->actingAs($this->agent)->getJson('/checks/agencies?q=sample')->assertExactJson([['id' => $agency->id, 'name' => 'Sample Realty', 'place' => "agency {$agency->id}"]]);
    $this->post("/checks/{$this->role->id}/agency", ['agency' => $agency->id])->assertSessionHas('message', 'We asked Sample Realty. You hear from us when they answer.');
    $request = AgencyRequest::query()->sole();

    $this->post("/team/asked/{$request->id}", ['yes' => true]);
    expect($request->refresh()->status)->toBe('waiting');
    $this->actingAs($owner)->get('/team')->assertInertia(fn ($page) => $page->where('asked.0.name', 'Noah Reid'));
    $this->post("/team/asked/{$request->id}", ['yes' => true])->assertSessionHas('message', 'Noah Reid is in your team now.');
    expect(Membership::query()->where(['user_id' => $this->agent->id, 'agency_id' => $agency->id])->sole()->status)->toBe('active');
    $this->post("/team/asked/{$request->id}", ['yes' => true])->assertNotFound();
});

it('knows a real phone number', function (string $phone, bool $right): void {
    expect(PhoneNumber::isRight($phone))->toBe($right);
})->with([
    ['0412 345 678', true], ['(03) 5200 0000', true], ['+61 412 345 678', true], ['+61 (0)412 345 678', true], ['1300 123 456', true], ['13 12 13', true], ['+91 98765 43210', true], ['+64 21 123 4567', true],
    ['0412 345 67', false], ['0412 345 6789', false], ['12345678', false], ['9999999999', false], ['+61 12', false], ['0112 345 678', false], ['phone', false],
]);

it('says that a press is still to do after someone confirmed who they are', function (): void {
    $this->withMiddleware(EnsureRecentSignIn::class);
    $boss = staff();
    $boss->forceFill(['password' => 'a-long-password-1'])->save();
    $this->actingAs($boss)->withSession([EnsureRecentSignIn::SESSION => 0])->from("/admin/people/{$this->agent->id}")
        ->post("/admin/people/{$this->agent->id}", ['do' => 'sign-out', 'reason' => 'They asked for it'])->assertRedirect('/account/confirm');
    $this->post('/account/confirm', ['way' => 'password', 'answer' => 'a-long-password-1'])->assertRedirect("/admin/people/{$this->agent->id}")->assertSessionHas('message', EnsureRecentSignIn::AGAIN_WORDS);
    $this->post("/admin/people/{$this->agent->id}", ['do' => 'sign-out', 'reason' => 'They asked for it'])->assertSessionHas('message', 'Noah was not signed in anywhere.');
});
