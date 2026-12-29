<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\LetterMail;
use App\Modules\People\AgentProfile;
use App\Modules\People\Contracts\Signatures;
use App\Modules\People\People;
use App\Platform\Roles\Role;

beforeEach(function (): void {
    $this->someone = function (Role $role): User {
        $user = User::factory()->create(['name' => 'Mia Chen']);
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, null, 'active')->id])->save();

        return $user;
    };
    $this->fields = ['headline' => 'Homes on the Bellarine', 'about' => null, 'phone' => '0400 000 000', 'address' => '1 Bay Road, Geelong', 'calendar_link' => 'https://calendly.com/mia', 'links' => ['facebook' => 'https://facebook.com/mia', 'instagram' => ''], 'is_shown' => true];
});

it('gives every role a profile, and only sellers of homes a public page', function (Role $role, bool $isPublic): void {
    $this->actingAs(($this->someone)($role))->get('/profile')->assertOk()->assertInertia(fn ($page) => $page->where('me.isPublic', $isPublic)->where('signature.card.name', 'Mia Chen')->where('signature.on', true)->where('bank.status', 'none'));
})->with([[Role::Buyer, false], [Role::Seller, false], [Role::Socialiser, false], [Role::Agent, true]]);

it('makes a signature from the profile, and leaves the email and mobile of the account alone', function (): void {
    $user = ($this->someone)(Role::Buyer);
    $email = $user->email;
    $this->actingAs($user)->post('/profile', [...$this->fields, 'email' => 'other@example.test'])->assertSessionHasNoErrors();
    expect($user->refresh()->email)->toBe($email);
    $card = app(Signatures::class)->of($user->id);
    expect($card)->toMatchArray(['name' => 'Mia Chen', 'closing' => 'Kind regards', 'line' => 'Homes on the Bellarine', 'calendar' => 'https://calendly.com/mia', 'links' => ['facebook' => 'https://facebook.com/mia']]);
    $mail = new LetterMail(new Letter('Hello', 'Hello', 'Ben', ['A line.'], signature: $card));
    $mail->assertSeeInHtml('Kind regards');
    $mail->assertSeeInHtml('https://facebook.com/mia');
    $mail->assertSeeInText('0400 000 000');
    $this->put('/profile/signature', ['look' => 'plain', 'closing' => 'Cheers', 'on' => false])->assertSessionHasNoErrors();
    expect(app(Signatures::class)->of($user->id))->toBeNull();
});

it('refuses a link that is not a web address', function (): void {
    $this->actingAs(($this->someone)(Role::Buyer))->post('/profile', [...$this->fields, 'links' => ['facebook' => 'javascript:alert(1)']])->assertSessionHasErrors('links.facebook');
    $this->post('/profile', [...$this->fields, 'links' => ['other' => 'https://example.test']])->assertSessionHasErrors('links');
    expect(AgentProfile::query()->count())->toBe(0);
});

it('counts in the menu what waits, and nothing else', function (): void {
    $this->actingAs(($this->someone)(Role::Buyer))->get('/dashboard')->assertInertia(fn ($page) => $page->where('todo', []));
});
