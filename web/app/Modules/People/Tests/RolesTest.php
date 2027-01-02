<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

it('switches role and menu on one account', function (): void {
    $user = User::factory()->create();
    app(People::class)->join($user, Role::Buyer);
    $this->actingAs($user)->post('/roles', ['role' => 'agent'])->assertRedirect();
    // Until the yes, the page with the details stands where the dashboard will be.
    $page = $this->followingRedirects()->get('/dashboard');
    $this->followRedirects = false;
    expect($page->inertiaProps('myRole.key'))->toBe('agent')->and(array_column($page->inertiaProps('menu'), 'label'))->toContain('My checks');

    $buyer = Membership::query()->where(['user_id' => $user->id, 'role' => 'buyer'])->sole();
    $this->post('/roles/switch', ['id' => (string) $buyer->id])->assertRedirect('/dashboard');
    $page = $this->get('/dashboard');
    expect($page->inertiaProps('myRole.key'))->toBe('buyer')->and(array_column($page->inertiaProps('menu'), 'label'))->not->toContain('My checks');
});

it('refuses a role that belongs to someone else', function (): void {
    $other = User::factory()->create();
    app(People::class)->join($other, Role::Agent);
    $user = User::factory()->create();
    app(People::class)->join($user, Role::Buyer);

    $theirs = Membership::query()->where(['user_id' => $other->id, 'role' => 'agent'])->sole();
    $this->actingAs($user)->post('/roles/switch', ['id' => (string) $theirs->id])->assertForbidden();
    $this->post('/roles/switch', ['id' => 'admin'])->assertForbidden();
    $this->get("/checks/{$theirs->id}")->assertNotFound();
    $this->post("/checks/{$theirs->id}", [])->assertNotFound();
});

it('holds each role once', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $this->post('/roles', ['role' => 'seller']);
    $this->post('/roles', ['role' => 'seller']);
    expect(Membership::query()->where(['user_id' => $user->id, 'role' => 'seller'])->count())->toBe(1);
});

it('opens only the parts of Admin a person was given', function (): void {
    $helper = User::factory()->staff()->create(['staff_areas' => ['approvals']]);
    $this->actingAs($helper)->get('/admin/approvals')->assertOk();
    $this->get('/admin/people')->assertForbidden();
    $this->get('/admin/integrations')->assertForbidden();
    $this->put('/admin/switches/module.design-guide', ['audience' => 'off', 'reason' => 'Trying'])->assertForbidden();
    expect(array_column($this->get('/admin')->inertiaProps('menu'), 'label'))->toBe(['Dashboard', 'To decide', 'Approvals', 'Design guide', 'Security']);
});

it('stops Admin people giving more than they have', function (): void {
    $lead = User::factory()->staff()->create(['staff_areas' => ['team', 'approvals']]);
    $full = staff();
    $this->actingAs($lead)->withSession(['auth.password_confirmed_at' => time()]);

    $this->post('/admin/team', ['name' => 'A', 'email' => 'a@example.test', 'areas' => ['integrations'], 'reason' => 'New person'])->assertSessionHasErrors('areas.0');
    $this->post('/admin/team', ['name' => 'A', 'email' => 'a@example.test', 'areas' => null, 'reason' => 'New person'])->assertSessionHasErrors('areas');
    $this->delete("/admin/team/{$full->id}", ['reason' => 'Trying it'])->assertForbidden();
    $this->put("/admin/team/{$lead->id}", ['areas' => ['team'], 'reason' => 'Myself'])->assertForbidden();
    $this->post('/admin/team', ['name' => 'A', 'email' => 'a@example.test', 'areas' => ['approvals'], 'reason' => 'New person'])->assertSessionHasNoErrors();
});

it('pauses, opens and resets an account, with a reason and a record', function (): void {
    $user = User::factory()->create();
    $this->actingAs(staff())->withSession(['auth.password_confirmed_at' => time()]);
    $this->post("/admin/people/{$user->id}", ['do' => 'pause'])->assertSessionHasErrors('reason');
    $this->post("/admin/people/{$user->id}", ['do' => 'pause', 'reason' => 'Asked by the member']);
    expect($user->refresh()->suspended_at)->not->toBeNull();
    $this->post("/admin/people/{$user->id}", ['do' => 'open', 'reason' => 'Asked by the member']);
    $this->post("/admin/people/{$user->id}", ['do' => 'reset', 'reason' => 'Lost the phone']);
    expect($user->refresh()->password)->toBeNull()->and($user->suspended_at)->toBeNull();
    expect(DB::table('audit_log')->where('action', 'person.admin-pause')->value('acting_as'))->toBe('SRE Admin');
});
