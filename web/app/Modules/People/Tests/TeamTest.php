<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Feeds\Connection;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Agency;
use App\Modules\People\Invitation;
use App\Modules\People\Kit;
use App\Modules\People\Membership;
use App\Modules\People\Office;
use App\Modules\People\People;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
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
    $this->actingAs($owner)->post('/team/invitations', ['emails' => ['Sam@example.test'], 'role' => 'staff', 'permissions' => ['listings']])->assertSessionHasNoErrors();
    $link = inviteLink('sam@example.test');
    auth()->logout();
    $this->flushSession();

    $this->get($link)->assertOk();
    $this->post($link, ['name' => 'Sam Lee', 'agree' => true])->assertRedirect('/dashboard');
    $sam = User::query()->where('email', 'sam@example.test')->sole();
    expect($this->actingAs($sam)->get('/account/security')->inertiaProps('myRole.agency'))->toBe('Sample Realty');
    $this->post($link)->assertStatus(410);
});

it('keeps an invitation for its own email', function (): void {
    [$owner] = agency();
    $this->actingAs($owner)->post('/team/invitations', ['emails' => ['sam@example.test'], 'role' => 'agent', 'permissions' => []]);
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
    $this->actingAs($manager)->post('/team/invitations', ['emails' => ['a@example.test'], 'role' => 'staff', 'permissions' => ['billing']])->assertSessionHasErrors('permissions.0');
    $this->post('/team/invitations', ['emails' => ['a@example.test'], 'role' => 'staff', 'permissions' => ['listings']])->assertSessionHasNoErrors();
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

it('hands every home and open lead to someone when a person leaves', function (): void {
    [$owner, $agency] = agency();
    $mia = member($agency, Role::Agent, ['listings', 'leads']);
    $tom = member($agency, Role::Agent, ['listings', 'leads']);
    $home = fn (string $status): Listing => Listing::query()->create(['agency_id' => $agency->id, 'agent_id' => $mia->id, 'kind' => 'residential', 'status' => $status, 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220']);
    [$live, $draft, $sold] = [$home('active'), $home('draft'), $home('sold')];
    $board = Board::ofAgency($agency->id);
    $lead = Lead::query()->create(['board' => $board, 'stage_id' => Board::stages($board)->first()->id, 'kind' => 'home', 'subject_id' => $live->id, 'about' => 'A home', 'agent_id' => $mia->id, 'name' => 'Ben', 'agreed' => 'Yes', 'moved_at' => now()]);
    $link = Connection::query()->create(['agency_id' => $agency->id, 'user_id' => $mia->id, 'crm' => 'eagle', 'code' => 'SREABCDE']);
    $sent = Invitation::query()->create(['agency_id' => $agency->id, 'email' => 'x@example.test', 'role' => 'staff', 'permissions' => [], 'token_hash' => str_repeat('b', 64), 'invited_by' => $mia->id, 'expires_at' => now()->addDay()]);
    $id = Membership::query()->where('user_id', $mia->id)->value('id');

    $this->actingAs($owner)->get('/team')->assertInertia(fn ($page) => $page->where('people.1.homes', 2)->where('people.1.leads', 1));
    $this->delete("/team/{$id}", ['reason' => 'New job', 'heir' => $mia->id])->assertSessionHasErrors('heir');
    $this->delete("/team/{$id}", ['reason' => 'New job', 'heir' => $tom->id])->assertSessionHasNoErrors();

    expect([$live->refresh()->agent_id, $draft->refresh()->agent_id, $sold->refresh()->agent_id, $lead->refresh()->agent_id])->toBe([$tom->id, $tom->id, $mia->id, $tom->id])
        ->and($link->refresh()->is_on)->toBeFalse()->and($sent->refresh()->ended_at)->not->toBeNull();
    $this->actingAs($mia->refresh())->get('/listings')->assertNotFound();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($tom->email));
});

it('lets a person work until their last day, and then no longer', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Australia/Melbourne'));
    [$owner, $agency] = agency();
    $mia = member($agency, Role::Agent, ['listings']);
    $home = Listing::query()->create(['agency_id' => $agency->id, 'agent_id' => $mia->id, 'kind' => 'residential', 'status' => 'active']);
    $id = Membership::query()->where('user_id', $mia->id)->value('id');
    $this->actingAs($mia)->post('/roles/leave', ['id' => $id, 'last_day' => '2027-02-12'])->assertRedirect('/roles');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($owner->email) && str_contains($mail->letter->subject, 'leaves on 12 February'));

    $this->travelTo(CarbonImmutable::parse('2027-02-12 23:30', 'Australia/Melbourne'));
    $this->artisan('people:leavers');
    $this->get('/listings')->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-02-13 00:10', 'Australia/Melbourne'));
    $this->artisan('people:leavers');
    // Nobody was chosen, so the owner has them.
    expect($home->refresh()->agent_id)->toBe($owner->id);
    $this->actingAs($mia->refresh())->get('/listings')->assertNotFound();

    $this->actingAs($owner)->post('/roles/leave', ['id' => Membership::query()->where('user_id', $owner->id)->value('id')])->assertNotFound();
});

it('keeps offices inside their agency', function (): void {
    [$owner, $agency] = agency();
    [$other, $theirs] = agency();
    $this->actingAs($other)->post('/team/offices', ['name' => 'Hill'])->assertSessionHasNoErrors();
    $foreign = Office::query()->sole()->id;
    $mia = Membership::query()->where('user_id', member($agency, Role::Agent, [])->id)->sole();
    $this->actingAs($owner)->post('/team/offices', ['name' => 'Geelong', 'address' => '1 Bay Road'])->assertSessionHasNoErrors();
    $this->post('/team/offices', ['name' => 'Geelong'])->assertSessionHasErrors('name');
    $this->post("/team/offices/{$foreign}", ['name' => 'Mine'])->assertNotFound();
    $this->put("/team/{$mia->id}", ['permissions' => [], 'office' => $foreign])->assertSessionHasErrors('office');
    $here = Office::query()->where('agency_id', $agency->id)->value('id');
    $this->put("/team/{$mia->id}", ['permissions' => [], 'office' => $here, 'pays' => 'own'])->assertSessionHasNoErrors();
    expect($mia->refresh()->only(['office_id', 'pays']))->toBe(['office_id' => $here, 'pays' => 'own']);
    $this->delete("/team/offices/{$here}")->assertSessionHasNoErrors();
    expect($mia->refresh()->office_id)->toBeNull()->and($mia->status)->toBe('active');
});

it('invites many people at once, with a role that is kept', function (): void {
    [$owner, $agency] = agency();
    $this->actingAs($owner)->get('/team')->assertInertia(fn ($page) => $page->has('kits', 7)->where('kits.1.role', 'property-manager'));
    $this->post('/team/kits', ['name' => 'Weekend team', 'role' => 'staff', 'permissions' => ['inspections']])->assertSessionHasNoErrors();
    $this->post('/team/kits', ['name' => 'Weekend team', 'role' => 'staff', 'permissions' => ['inspections']])->assertSessionHasErrors('name');
    $this->get('/team')->assertInertia(fn ($page) => $page->has('kits', 8)->where('kits.7.rights', ['inspections']));
    $this->post('/team/invitations', ['emails' => ['a@example.test', 'B@example.test', 'b@example.test'], 'role' => 'property-manager', 'permissions' => ['listings']])->assertSessionHasNoErrors();
    expect(Invitation::query()->pluck('email')->all())->toBe(['a@example.test', 'b@example.test'])->and(Invitation::query()->firstOrFail()->role)->toBe(Role::PropertyManager);
    $sam = member($agency, Role::Staff, ['team']);
    $this->post('/team/invitations', ['emails' => [$sam->email], 'role' => 'staff', 'permissions' => []])->assertSessionHasErrors('emails');
    $this->post('/team/invitations', ['emails' => ['not an email'], 'role' => 'staff', 'permissions' => []])->assertSessionHasErrors('emails.0');

    // Nobody keeps a role with rights they do not hold, and no agency sees the role of another.
    $this->actingAs($sam)->post('/team/kits', ['name' => 'All', 'role' => 'staff', 'permissions' => ['billing']])->assertSessionHasErrors('permissions.0');
    [$other] = agency();
    $kit = Kit::query()->sole();
    $this->actingAs($other)->get('/team')->assertInertia(fn ($page) => $page->has('kits', 7));
    $this->delete("/team/kits/{$kit->id}")->assertNotFound();
    $this->actingAs($owner)->delete("/team/kits/{$kit->id}")->assertSessionHasNoErrors();
});

it('keeps roles for the SRE team apart from agencies', function (): void {
    $this->withoutMiddleware(EnsureRecentSignIn::class);
    $this->actingAs(staff())->post('/admin/team/kits', ['name' => 'Weekend help', 'areas' => ['support']])->assertSessionHasNoErrors();
    $this->get('/admin/team')->assertInertia(fn ($page) => $page->has('kits', 6)->where('kits.5.name', 'Weekend help'));
    [$owner] = agency();
    $this->actingAs($owner)->delete('/team/kits/'.Kit::query()->sole()->id)->assertNotFound();
});
