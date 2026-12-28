<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Agency;
use App\Modules\People\AgencyRequests;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;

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
    expect(($this->roles)($this->noah))->toBe(['buyer active', "agent in agency {$status}"]);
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
