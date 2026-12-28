<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Membership;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    app(Features::class)->change('inbox.on', Audience::Everyone, 'test');
    $this->join = function (string $name, Role $role): User {
        $user = User::factory()->create(['name' => $name]);
        app(Memberships::class)->join($user, $role);

        return $user;
    };
    $this->mia = ($this->join)('Mia Chen', Role::Buyer);
    $this->tom = ($this->join)('Tom Brown', Role::Socialiser);
});

it('finds a member by role and first name, and never shows how to reach them', function (): void {
    $found = $this->actingAs($this->mia)->getJson('/messages/people?role=socialiser&q=to')->assertOk();
    expect($found->json('0.name'))->toBe('Tom B.')->and($found->getContent())->not->toContain('Brown')->not->toContain($this->tom->email);
    // A family name does not find a private person.
    expect($this->getJson('/messages/people?role=socialiser&q=brown')->json())->toBe([])->and($this->getJson('/messages/people?role=admin&q=')->status())->toBe(422);
    $this->actingAs($this->tom)->put('/messages/open', ['open' => false]);
    expect($this->actingAs($this->mia)->getJson('/messages/people?role=socialiser&q=')->json())->toBe([]);
    $this->post("/messages/people/{$this->tom->id}", ['words' => 'Hello there'])->assertSessionHasErrors(['words' => 'This person does not take new messages.']);
});

it('lets one message go until there is an answer, and only a few new people a day', function (): void {
    $this->actingAs($this->mia)->post("/messages/people/{$this->tom->id}", ['words' => 'Hello Tom'])->assertRedirect();
    $thread = (int) DB::table('threads')->value('id');
    $this->postJson("/messages/{$thread}", ['words' => 'Are you there?', 'key' => 'abcdefgh1'])->assertStatus(422);
    $this->actingAs($this->tom)->postJson("/messages/{$thread}", ['words' => 'Hi Mia', 'key' => 'abcdefgh2'])->assertOk();
    $this->actingAs($this->mia)->postJson("/messages/{$thread}", ['words' => 'Great', 'key' => 'abcdefgh3'])->assertOk();

    app(Settings::class)->set('inbox.new-people', 1, 'test');
    $ann = ($this->join)('Ann Lee', Role::Seller);
    $this->post("/messages/people/{$ann->id}", ['words' => 'Hello Ann'])->assertSessionHasErrors('words');
    // Someone they know already is not new.
    $this->post("/messages/people/{$this->tom->id}", ['words' => 'Hello again'])->assertRedirect("/messages/{$thread}");
    $this->travel(25)->hours();
    $this->post("/messages/people/{$ann->id}", ['words' => 'Hello Ann'])->assertSessionHasNoErrors();
});

it('opens the last role after sign-in, or the highest one when SRE chose that', function (): void {
    app(Memberships::class)->join($this->mia, Role::Seller);
    $of = fn (Role $role): string => (string) Membership::query()->where(['user_id' => $this->mia->id, 'role' => $role->value])->value('id');
    $this->mia->forceFill(['last_role' => $of(Role::Buyer)])->save();
    auth()->login($this->mia);
    expect($this->mia->refresh()->last_role)->toBe($of(Role::Buyer));
    app(Settings::class)->set('people.highest-first', true, 'test');
    auth()->login($this->mia);
    expect($this->mia->refresh()->last_role)->toBe($of(Role::Seller));
});
