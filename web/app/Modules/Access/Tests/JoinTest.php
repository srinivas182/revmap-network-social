<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Phone;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Membership;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

$details = fn (string $role, string $email = 'mia@example.test'): array => ['role' => $role, 'name' => 'Mia Chen', 'email' => $email, 'agree' => true];

it('creates an account only after the code', function () use ($details): void {
    $this->post('/join', $details('socialiser'))->assertRedirect('/join');
    expect(User::query()->count())->toBe(0);

    $this->post('/join/code', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/join/code', ['code' => lastCode('mia@example.test')])->assertRedirect('/account/protect');

    $user = User::query()->sole();
    $this->assertAuthenticatedAs($user);
    expect(Membership::query()->where('user_id', $user->id)->pluck('role')->map->value->all())->toBe(['buyer', 'socialiser']);
    expect($user->share_code)->toHaveLength(8);
});

it('does not say that an email already has an account', function () use ($details): void {
    User::factory()->create(['email' => 'mia@example.test']);
    $this->post('/join', [...$details('buyer'), 'name' => 'Mia 123'])->assertSessionHasErrors('name');
    $this->post('/join', $details('buyer'))->assertRedirect('/join')->assertSessionHasNoErrors();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->code === null && $mail->letter->button === 'Sign in');
    $this->post('/join/code', ['code' => '123456'])->assertSessionHasErrors('code');
});

it('gives the credit to the person whose invitation was opened last, before joining', function () use ($details): void {
    [$first, $second] = [User::factory()->create(['name' => 'Fay First']), User::factory()->create(['name' => 'Sam Second'])];
    $this->get("/r/{$first->share_code}")->assertRedirect('/join')->assertCookie('sre_introducer', $first->share_code);
    $this->withCookie('sre_introducer', (string) $first->share_code)->get("/r/{$second->share_code}")->assertCookie('sre_introducer', $second->share_code);
    // A link that belongs to nobody takes nothing away.
    $this->withCookie('sre_introducer', (string) $second->share_code)->get('/r/ZZZZZZZZ')->assertRedirect('/join')->assertCookieMissing('sre_introducer');

    app(Features::class)->change('module.network', Audience::Everyone, 'test');
    expect($this->withCookie('sre_introducer', (string) $second->share_code)->get('/join')->inertiaProps('by'))->toBe('Sam S.');
    $this->withCookie('sre_introducer', (string) $second->share_code)->post('/join', $details('buyer'));
    $this->withCookie('sre_introducer', (string) $second->share_code)->post('/join/code', ['code' => lastCode('mia@example.test')]);
    $mia = User::query()->where('email', 'mia@example.test')->sole();
    expect($mia->introduced_by)->toBe($second->id);

    // After joining nothing changes it.
    $this->actingAs($mia)->get("/r/{$first->share_code}");
    expect($mia->refresh()->introduced_by)->toBe($second->id);
});

it('never lets anyone choose Admin or agency staff', function (string $role) use ($details): void {
    $this->post('/join', $details($role))->assertSessionHasErrors('role');
})->with(['admin', 'staff']);

it('closes joining while no email service is on', function () use ($details): void {
    config(['mail.server_mailer' => 'log']);
    expect($this->get('/join')->inertiaProps('open'))->toBeFalse();
    $this->post('/join', $details('buyer'))->assertStatus(503);
});

it('reads Australian mobiles', function (string $typed, ?string $saved): void {
    expect(Phone::tidy($typed))->toBe($saved);
})->with([['0412 345 678', '+61412345678'], ['+61 412 345 678', '+61412345678'], ['412345678', '+61412345678'], ['03 5222 1111', null], ['0412', null]]);

it('lets a whole office behind one address use the site', function (): void {
    foreach (range(1, 40) as $person) {
        $this->post('/login', ['email' => "person{$person}@example.test"])->assertStatus(302)->assertSessionHasNoErrors();
        $this->post('/login/restart');
    }
});

it('lets a tester join with 123456 on a test server only', function () use ($details): void {
    $this->post('/join', $details('buyer'));
    $this->post('/join/code', ['code' => '123456'])->assertSessionHasErrors('code');
    config(['access.test_code' => true]);
    $this->post('/join/code', ['code' => '123456'])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    $this->post('/sign-out');

    // An email that has an account already gets no second one.
    $this->post('/join', $details('buyer'));
    $this->post('/join/code', ['code' => '123456'])->assertSessionHasErrors('code');
});
