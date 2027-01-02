<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Agency;
use App\Modules\People\AgencyRequests;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Invitation;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->people = app(People::class);
    $this->boss = User::factory()->create();
    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $this->boss->id]);
    $this->people->add($this->boss, Role::Agency, $this->agency, 'active');
    $this->noah = User::factory()->create();
    app(Memberships::class)->join($this->noah, Role::Agent);
    $this->roles = fn (User $user): array => Membership::query()->where('user_id', $user->id)->where('status', '<>', 'ended')->orderBy('id')->get()->map(fn (Membership $one): string => $one->role->value.($one->agency_id === null ? '' : ' in agency').' '.$one->status)->all();
});

it('keeps one record when an agent joins an agency', function (string $status): void {
    $own = Membership::query()->where(['user_id' => $this->noah->id, 'role' => 'agent'])->sole();
    $own->update(['status' => $status]);
    $request = app(AgencyRequests::class)->ask($own, $this->agency->id);
    app(AgencyRequests::class)->decide($this->agency->id, $request->id, true, $this->boss);
    expect(($this->roles)($this->noah))->toBe(['buyer active', "agent in agency {$status}"])
        // They can work at once. Before, someone who asked an agency came in with no right at all.
        ->and(Membership::query()->where(['user_id' => $this->noah->id, 'role' => 'agent'])->sole()->permissions)->toContain('listings', 'crm', 'publish')->not->toContain('billing', 'team');
})->with(['todo', 'waiting', 'active']);

it('allows one kind of agent, until SRE allows more', function (): void {
    $this->actingAs($this->noah)->post('/roles', ['role' => 'property-manager'])->assertSessionHasErrors('role');
    expect(array_column($this->get('/roles')->inertiaProps('open'), 'key'))->not->toContain('property-manager', 'buyers-agent', 'community')->toContain('seller');
    app(Settings::class)->set('people.one-agent-type', false, 'test');
    $this->post('/roles', ['role' => 'property-manager'])->assertSessionHasNoErrors();
});

it('gives a community group a login of its own', function (): void {
    $group = User::factory()->create();
    app(Memberships::class)->join($group, Role::Community);
    expect(($this->roles)($group))->toBe(['community todo']);
    $this->actingAs($group)->post('/roles', ['role' => 'seller'])->assertSessionHasErrors('role');
    $this->actingAs($this->noah)->post('/roles', ['role' => 'community'])->assertSessionHasErrors('role');
    app(Settings::class)->set('people.community-alone', false, 'test');
    $this->post('/roles', ['role' => 'community'])->assertSessionHasNoErrors();
});

it('lets an agent work for one agency, until SRE allows two', function (): void {
    $own = $this->people->bring($this->noah, Role::Agent, $this->agency);
    $second = Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => User::factory()->create()->id]);
    $this->people->add($second->owner_id === null ? $this->boss : User::query()->findOrFail($second->owner_id), Role::Agency, $second, 'active');
    $alone = $this->people->add($this->noah, Role::Agent);
    expect(fn () => app(AgencyRequests::class)->ask($alone, $second->id))->toThrow(ValidationException::class, 'You work for Coast Realty');
    app(Settings::class)->set('people.one-agency', false, 'test');
    expect(app(AgencyRequests::class)->ask($alone, $second->id)->status)->toBe('waiting')->and($own->agency_id)->toBe($this->agency->id);
});

it('shows HQ who waits for approval, with a button', function (): void {
    $own = Membership::query()->where(['user_id' => $this->noah->id, 'role' => 'agent'])->sole();
    $own->update(['status' => 'waiting']);
    $check = $own->checks()->create(['abn' => '51824753556', 'status' => 'waiting']);
    $this->actingAs(User::factory()->create(['is_staff' => true, 'staff_areas' => null]))->get('/admin/people')->assertInertia(fn ($page) => $page->where('toApprove', 1)->where("waiting.{$this->noah->id}", $check->id));
});

it('says on the invitation why an agent of another agency cannot accept yet', function (): void {
    $this->people->bring($this->noah, Role::Agent, $this->agency);
    $boss = User::factory()->create();
    $hill = Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => $boss->id]);
    $token = str_repeat('a', 48);
    Invitation::query()->create(['agency_id' => $hill->id, 'email' => $this->noah->email, 'role' => Role::Agent, 'permissions' => [], 'pays' => 'agency', 'token_hash' => hash('sha256', $token), 'invited_by' => $boss->id, 'expires_at' => now()->addDay()]);
    $this->actingAs($this->noah)->get("/invite/{$token}")->assertInertia(fn ($page) => $page->where('other', 'Coast Realty'));
    $this->post("/invite/{$token}")->assertSessionHasErrors('agency');
    Membership::query()->where(['user_id' => $this->noah->id, 'agency_id' => $this->agency->id])->update(['status' => 'ended']);
    Membership::query()->where(['user_id' => $this->noah->id, 'agency_id' => $this->agency->id])->sole()->checks()->create(['abn' => '51824753556', 'licence_number' => '0123', 'licence_state' => 'VIC', 'licence_expires_on' => '2030-01-01', 'status' => 'approved']);
    $this->get("/invite/{$token}")->assertInertia(fn ($page) => $page->where('other', null));
    $this->post("/invite/{$token}")->assertSessionHasNoErrors();
    // The new agency gets the same ABN and licence, and nobody types them twice.
    $new = Membership::query()->where(['user_id' => $this->noah->id, 'agency_id' => $hill->id])->sole();
    $this->get("/checks/{$new->id}")->assertInertia(fn ($page) => $page->where('last', null)->where('before.abn', '51824753556')->where('before.licence_expires_on', '2030-01-01'));
});

it('lets HQ find an agency by its name, its ABN or its owner', function (): void {
    $this->boss->update(['name' => 'Olivia Owner']);
    $this->agency->update(['abn' => '51824753556']);
    $new = User::factory()->create(['name' => 'Wes New', 'email' => 'wes.new@example.test']);
    $this->people->add($new, Role::Agency, Agency::query()->create(['name' => 'River Homes', 'owner_id' => $new->id]), 'waiting');
    $this->people->add($this->noah, Role::Agent, $this->agency, 'active');
    $found = fn (string $query): array => array_column($this->actingAs(staff())->get("/admin/agencies{$query}")->assertOk()->inertiaProps('agencies'), 'name');
    // Who waits for SRE stands first.
    expect($found(''))->toBe(['River Homes', 'Coast Realty'])->and($found('?search=coast'))->toBe(['Coast Realty'])->and($found('?search=51 824 753'))->toBe(['Coast Realty'])->and($found('?search=olivia'))->toBe(['Coast Realty'])->and($found('?state=waiting'))->toBe(['River Homes'])->and($found('?state=active&search=river'))->toBe([]);
    $this->get('/admin/agencies?state=active')->assertInertia(fn ($page) => $page->where('agencies.0.people', 1)->where('agencies.0.homes', 0)->where('counts', ['waiting' => 1, 'active' => 1, 'paused' => 0]));
    // The people of an agency come with its name.
    expect(array_column($this->get('/admin/people?search=coast realty')->inertiaProps('people'), 'id'))->toEqualCanonicalizing([$this->boss->id, $this->noah->id]);
    $this->actingAs($this->boss)->get('/admin/agencies')->assertNotFound();
});
