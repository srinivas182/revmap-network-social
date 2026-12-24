<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\Invitation;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

/** @return array{User, Agency} */
function agency(): array
{
    $owner = User::factory()->create();
    $agency = Agency::query()->create(['name' => 'Sample Realty', 'owner_id' => $owner->id]);
    $role = app(People::class)->add($owner, Role::Agency, $agency, 'active');
    $owner->forceFill(['last_role' => (string) $role->id])->save();

    return [$owner, $agency];
}

function member(Agency $agency, Role $role, array $permissions): User
{
    $user = User::factory()->create();
    $membership = app(People::class)->add($user, $role, $agency, 'active', $permissions);
    $user->forceFill(['last_role' => (string) $membership->id])->save();

    return $user;
}

function inviteLink(string $to): string
{
    return (string) parse_url((string) Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to))->last()?->letter->link, PHP_URL_PATH);
}

it('brings a new person into the team in one step', function (): void {
    [$owner] = agency();
    $this->actingAs($owner)->post('/team/invitations', ['email' => 'Sam@example.test', 'role' => 'staff', 'permissions' => ['listings']])->assertSessionHasNoErrors();
    $link = inviteLink('sam@example.test');
    auth()->logout();
    $this->flushSession();

    $this->get($link)->assertOk();
    $this->post($link, ['name' => 'Sam Lee', 'agree' => true])->assertRedirect('/dashboard');
    $sam = User::query()->where('email', 'sam@example.test')->sole();
    expect($this->actingAs($sam)->get('/account/security')->inertiaProps('role.agency'))->toBe('Sample Realty');
    $this->post($link)->assertStatus(410);
});

it('keeps an invitation for its own email', function (): void {
    [$owner] = agency();
    $this->actingAs($owner)->post('/team/invitations', ['email' => 'sam@example.test', 'role' => 'agent', 'permissions' => []]);
    $this->actingAs(User::factory()->create())->post(inviteLink('sam@example.test'))->assertForbidden();
    expect(Invitation::query()->sole()->accepted_at)->toBeNull();
});

it('never lets one agency touch another', function (): void {
    [$owner, $mine] = agency();
    [, $theirs] = agency();
    $stranger = Membership::query()->where('user_id', member($theirs, Role::Staff, ['listings'])->id)->sole();
    $invitation = Invitation::query()->create(['agency_id' => $theirs->id, 'email' => 'x@example.test', 'role' => 'staff', 'permissions' => [], 'token_hash' => str_repeat('a', 64), 'invited_by' => $theirs->owner_id, 'expires_at' => now()->addDay()]);
    $this->actingAs($owner);

    $this->put("/team/{$stranger->id}", ['permissions' => []])->assertNotFound();
    $this->delete("/team/{$stranger->id}", ['reason' => 'Trying'])->assertNotFound();
    $this->delete("/team/invitations/{$invitation->id}")->assertNotFound();
    expect($this->get('/team')->inertiaProps('people'))->toHaveCount(1);
    expect($stranger->refresh()->status)->toBe('active');
});

it('lets a person give only what they hold', function (): void {
    [, $agency] = agency();
    $manager = member($agency, Role::Staff, ['team', 'listings']);
    $this->actingAs($manager)->post('/team/invitations', ['email' => 'a@example.test', 'role' => 'staff', 'permissions' => ['billing']])->assertSessionHasErrors('permissions.0');
    $this->post('/team/invitations', ['email' => 'a@example.test', 'role' => 'staff', 'permissions' => ['listings']])->assertSessionHasNoErrors();
    $this->actingAs(member($agency, Role::Staff, ['listings']))->get('/team')->assertForbidden();
});

it('ends access at once', function (): void {
    [$owner, $agency] = agency();
    $person = member($agency, Role::Staff, ['team']);
    $this->actingAs($person)->get('/team')->assertOk();
    $membership = Membership::query()->where('user_id', $person->id)->sole();
    $this->actingAs($owner)->delete("/team/{$membership->id}", ['reason' => 'Left the agency']);
    $this->actingAs($person)->get('/team')->assertNotFound();
});

it('protects the owner from the team', function (): void {
    [$owner, $agency] = agency();
    $membership = Membership::query()->where('user_id', $owner->id)->sole();
    $this->actingAs(member($agency, Role::Staff, ['team']))->delete("/team/{$membership->id}", ['reason' => 'Trying'])->assertNotFound();
});
