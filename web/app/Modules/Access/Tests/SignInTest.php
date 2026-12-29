<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Device;
use App\Modules\Integrations\Integration;
use App\Modules\Messages\LetterMail;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => Mail::fake());

it('lets a member in with an email code', function (): void {
    $user = User::factory()->create(['email' => 'mia@example.test', 'password' => null]);
    app(People::class)->join($user, Role::Buyer);

    $this->post('/login', ['email' => 'Mia@Example.test'])->assertRedirect('/login');
    $this->post('/login/answer', ['answer' => lastCode('mia@example.test')])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseHas('audit_log', ['action' => 'person.signed-in', 'user_id' => $user->id]);
    expect(Device::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('uses a code once', function (): void {
    User::factory()->create(['email' => 'mia@example.test']);
    $this->post('/login', ['email' => 'mia@example.test']);
    $code = lastCode('mia@example.test');
    $this->post('/login/answer', ['answer' => $code])->assertSessionHasNoErrors();
    $this->post('/sign-out');

    $this->withSession(['sign_in' => ['email' => 'mia@example.test', 'proved' => [], 'step' => 'email']]);
    $this->post('/login/answer', ['answer' => $code])->assertSessionHasErrors('answer');
    $this->assertGuest();
});

it('looks the same for an email with no account, and helps by email instead', function (): void {
    User::factory()->create(['email' => 'mia@example.test']);
    $props = function (string $email): array {
        $this->post('/login', ['email' => $email]);
        $now = $this->get('/login')->inertiaProps('now');
        $this->post('/login/restart');

        return array_diff_key($now, ['email' => 1, 'sentTo' => 1]);
    };

    expect($props('nobody@example.test'))->toBe($props('mia@example.test'));
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('nobody@example.test') && $mail->letter->code === null);
});

it('asks SRE staff and agents for a second, different proof', function (Closure $make): void {
    $user = $make();
    $this->post('/login', ['email' => $user->email]);
    $this->post('/login/answer', ['answer' => lastCode($user->email)])->assertRedirect('/login');
    $this->assertGuest();
    expect($this->get('/login')->inertiaProps('now.step'))->toBe('password');

    $this->post('/login/answer', ['answer' => 'wrong'])->assertSessionHasErrors('answer');
    $this->post('/login/answer', ['answer' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
})->with([
    'staff' => [fn (): User => staff()],
    'agent' => [function (): User {
        $user = User::factory()->create();
        app(People::class)->join($user, Role::Agent);

        return $user;
    }],
]);

it('works with a password alone until an email service is on', function (): void {
    config(['mail.server_mailer' => 'log']);
    $user = staff();
    $this->post('/login', ['email' => $user->email]);
    $this->post('/login/answer', ['answer' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    Mail::assertNothingQueued();
});

it('sends the second code by text when the mobile is proved', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'x'], 201)]);
    Integration::query()->create(['service' => 'twilio', 'credentials' => ['account_sid' => 'AC1', 'auth_token' => 't', 'sender' => 'SRE'], 'is_on' => true]);
    $user = User::factory()->create(['two_step' => true, 'password' => null, 'phone' => '+61412345678', 'phone_verified_at' => now()]);

    $this->post('/login', ['email' => $user->email]);
    $this->post('/login/answer', ['answer' => lastCode($user->email)]);
    expect($this->get('/login')->inertiaProps('now.sentTo'))->toBe('the mobile ending in 678');

    $text = Http::recorded()->last()[0];
    expect($text['To'])->toBe('+61412345678');
    $this->post('/login/answer', ['answer' => substr($text['Body'], 0, 6)])->assertRedirect('/dashboard');
});

it('stops guessing', function (): void {
    User::factory()->create(['email' => 'mia@example.test']);
    $this->post('/login', ['email' => 'mia@example.test']);
    $code = lastCode('mia@example.test');

    foreach (range(1, 6) as $ignored) {
        $this->post('/login/answer', ['answer' => '000000']);
    }

    $this->post('/login/answer', ['answer' => $code])->assertSessionHasErrors(['answer' => 'Too many tries. Please wait 5 minutes and try again.']);
    $this->assertGuest();
});

it('never keeps a code in plain text', function (): void {
    User::factory()->create(['email' => 'mia@example.test']);
    $this->post('/login', ['email' => 'mia@example.test']);

    expect(json_encode(Cache::get('code:sign-in-email:'.sha1('mia@example.test'))))->not->toContain(lastCode('mia@example.test'));
});

it('ends a session at once when the device is signed out elsewhere', function (): void {
    $user = User::factory()->create();
    app(People::class)->join($user, Role::Buyer);
    $this->post('/login', ['email' => $user->email]);
    $this->post('/login/answer', ['answer' => lastCode($user->email)]);
    $this->get('/dashboard')->assertOk();

    Device::query()->update(['ended_at' => now()]);
    $this->getJson('/dashboard')->assertUnauthorized();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('stops a paused account at once', function (): void {
    $user = User::factory()->create();
    app(People::class)->join($user, Role::Buyer);
    $this->actingAs($user)->get('/dashboard')->assertOk();
    $user->forceFill(['suspended_at' => now()])->save();
    $this->get('/dashboard')->assertRedirect('/login');
});

it('makes an agent protect the account before anything else', function (): void {
    $user = User::factory()->create(['password' => null]);
    app(People::class)->join($user, Role::Agent);
    $this->actingAs($user)->get('/dashboard')->assertRedirect('/account/protect');
    $this->withSession(['auth.password_confirmed_at' => time()])->put('/account/password', ['password' => 'a-long-password', 'first' => true]);
    // Protected now. The next step is the approval.
    $this->get('/dashboard')->assertRedirect('/checks/'.$user->refresh()->last_role);
});

it('asks who you are again before a sensitive change', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/account/password', ['password' => 'a-long-password'])->assertRedirect('/account/confirm');
    $this->getJson('/user/passkeys/options')->assertStatus(423);

    $this->post('/account/confirm', ['way' => 'password', 'answer' => 'wrong'])->assertSessionHasErrors('answer');
    $this->post('/account/confirm', ['way' => 'password', 'answer' => 'password'])->assertSessionHasNoErrors();
    $this->getJson('/user/passkeys/options')->assertOk()->assertJsonPath('options.authenticatorSelection.userVerification', 'required');
});

it('asks on the spot when the page can show a window, so nothing that was typed is lost', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->from('/account/security')->put('/account/password', ['password' => 'a-long-password'], ['X-Ask-Here' => '1'])->assertRedirect('/account/security')->assertSessionHasErrors('is_it_you');
    $this->getJson('/account/confirm')->assertOk()->assertJson(['email' => $user->email, 'hasPassword' => true]);
    $this->postJson('/account/confirm', ['way' => 'password', 'answer' => 'wrong'])->assertJsonValidationErrors('answer');
    $this->postJson('/account/confirm', ['way' => 'password', 'answer' => 'password'])->assertOk()->assertExactJson(['ok' => true]);
    $this->put('/account/password', ['password' => 'a-long-password'], ['X-Ask-Here' => '1'])->assertSessionHasNoErrors();
});

it('keeps visitors and members out of every Admin page', function (string $page): void {
    $this->get($page)->assertRedirect('/login');
    $member = User::factory()->create();
    app(People::class)->join($member, Role::Buyer);
    $this->actingAs($member)->get($page)->assertNotFound();
    $this->actingAs(staff())->get($page)->assertOk();
})->with(['/admin', '/admin/integrations', '/admin/integrations/stripe', '/admin/modules', '/admin/health', '/admin/backups', '/admin/activity', '/admin/design-guide', '/admin/people', '/admin/approvals', '/admin/team']);

it('adds a staff account without showing the password', function (): void {
    $this->artisan('platform:staff', ['email' => 'New@Example.test'])
        ->expectsQuestion('Choose a password (12 characters or more)', 'a-long-password')->assertSuccessful();

    expect(User::query()->where('email', 'new@example.test')->first()?->is_staff)->toBeTrue();
});
