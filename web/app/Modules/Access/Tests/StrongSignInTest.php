<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\Device;
use App\Modules\Access\Devices;
use App\Modules\Access\Puzzle;
use App\Modules\Access\SecondProofs;
use App\Modules\Access\Totp;
use App\Modules\Integrations\Integration;
use App\Modules\Messages\LetterMail;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;

beforeEach(function (): void {
    Mail::fake();
    $this->on = fn (string ...$keys) => array_map(fn (string $key) => app(Features::class)->change($key, Audience::Everyone, 'test'), $keys);
    $this->agent = function (array $with = []): User {
        $user = User::factory()->create($with);
        app(People::class)->join($user, Role::Agent);

        return $user;
    };
    $this->withApp = function (User $user): string {
        $secret = Totp::secret();
        app(SecondProofs::class)->addApp($user, $secret, Totp::code($secret, Totp::step() - 1));

        return $secret;
    };
    $this->first = function (User $user): void {
        $this->post('/login', ['email' => $user->email]);
        $this->post('/login/answer', ['answer' => lastCode($user->email)]);
    };
    $this->letter = fn (User $user): ?LetterMail => Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($user->email))->last();
});

it('makes the same codes as every authenticator app', function (int $time, string $code): void {
    // The examples of RFC 6238, with the secret "12345678901234567890".
    expect(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv($time, 30)))->toBe($code);
})->with([[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']]);

it('adds an authenticator app and shows ten backup codes once', function (): void {
    ($this->on)('access.authenticator');
    $user = ($this->agent)();
    $this->actingAs($user)->post('/account/authenticator')->assertRedirect('/account/confirm');
    $this->withSession(['auth.password_confirmed_at' => time()])->post('/account/authenticator');
    $setup = $this->get('/account/security')->inertiaProps('app.setup');
    expect($setup['link'])->toStartWith('otpauth://totp/Social%20Real%20Estate%3A')->toContain($setup['secret']);

    $this->post('/account/authenticator/code', ['code' => '000000'])->assertSessionHasErrors('code');
    expect(app(SecondProofs::class)->hasApp($user))->toBeFalse();
    $this->post('/account/authenticator/code', ['code' => Totp::code($setup['secret'], Totp::step())])->assertRedirect('/account/security');

    $page = $this->get('/account/security');
    expect($page->inertiaProps('app.codes'))->toHaveCount(10)->and($page->inertiaProps('app.left'))->toBe(10)->and($page->inertiaProps('app.setup'))->toBeNull();
    expect($this->get('/account/security')->inertiaProps('app.codes'))->toBeNull();
    expect(json_encode([DB::table('authenticators')->get(), DB::table('backup_codes')->get()]))->not->toContain($setup['secret'])->not->toContain(str_replace('-', '', $page->inertiaProps('app.codes.0')));
    expect(($this->letter)($user)->letter->subject)->toBe('Your sign-in has changed');
});

it('asks for the code from the app, and takes each code once', function (): void {
    $user = ($this->agent)();
    $secret = ($this->withApp)($user);
    ($this->first)($user);
    expect($this->get('/login')->inertiaProps('now.step'))->toBe('app');
    $code = Totp::code($secret, Totp::step());
    $this->post('/login/answer', ['answer' => $code])->assertRedirect('/dashboard');
    $this->post('/sign-out');

    ($this->first)($user);
    $this->post('/login/answer', ['answer' => $code])->assertSessionHasErrors('answer');
    $this->assertGuest();
});

it('takes a backup code once, and tells the person', function (): void {
    $user = ($this->agent)();
    ($this->withApp)($user);
    $codes = app(SecondProofs::class)->newCodes($user);
    ($this->first)($user);
    $this->post('/login/way', ['way' => 'backup']);
    $this->post('/login/answer', ['answer' => strtoupper($codes[3])])->assertRedirect('/dashboard');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->subject === 'A backup code was used' && str_contains($mail->letter->lines[0], '9 left'));
    $this->post('/sign-out');

    ($this->first)($user);
    $this->post('/login/way', ['way' => 'backup']);
    $this->post('/login/answer', ['answer' => $codes[3]])->assertSessionHasErrors('answer');
});

it('never opens with an app or backup code alone', function (string $way): void {
    $user = ($this->agent)();
    ($this->withApp)($user);
    $this->post('/login', ['email' => $user->email]);
    $this->post('/login/way', ['way' => $way])->assertStatus(422);
})->with(['app', 'backup']);

it('never takes a text as the second proof from staff or people who hold money or details of others', function (): void {
    Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'x'], 201)]);
    Integration::query()->create(['service' => 'twilio', 'credentials' => ['account_sid' => 'AC1', 'auth_token' => 't', 'sender' => 'SRE'], 'is_on' => true]);
    $phone = ['phone' => '+61412345678', 'phone_verified_at' => now()];
    $people = [staff(), ($this->agent)()];

    foreach ($people as $user) {
        $user->forceFill($phone)->save();
        ($this->first)($user);
        $now = $this->get('/login')->inertiaProps('now');
        expect($now['step'])->toBe('password')->and($now['others'])->not->toContain('text');
        $this->post('/login/way', ['way' => 'text']);
        Http::assertNothingSent();
        $this->post('/login/restart');
    }
});

it('does not let an agent in with an email code alone when they have a face or fingerprint', function (): void {
    $user = ($this->agent)(['password' => null]);
    $user->passkeys()->create(['name' => 'iPhone', 'credential_id' => 'x', 'credential' => ['x' => 1]]);
    ($this->first)($user);
    $this->assertGuest();
    expect($this->get('/login')->inertiaProps('now'))->step->toBe('passkey')->passkey->toBeTrue();
});

it('limits one account from every address together', function (): void {
    $user = User::factory()->create();
    $wrong = function (string $address) use ($user) {
        $this->withServerVariables(['REMOTE_ADDR' => $address])->withSession(['sign_in' => ['email' => $user->email, 'proved' => [], 'step' => 'password']]);

        return $this->post('/login/answer', ['answer' => 'wrong']);
    };

    foreach (range(1, 20) as $one) {
        $wrong("203.0.113.{$one}")->assertSessionHasErrors(['answer' => 'That email and password do not match.']);
    }

    // The next one comes from a new address, with the right password, and is stopped all the same.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])->withSession(['sign_in' => ['email' => $user->email, 'proved' => [], 'step' => 'password']]);
    $this->post('/login/answer', ['answer' => 'password'])->assertSessionHasErrors(['answer' => 'Too many tries. Please wait 60 minutes and try again.']);
    $this->assertGuest();
    expect(($this->letter)($user)->letter->subject)->toBe('We stopped someone at your account');
    $wrong('203.0.113.98');
    Mail::assertQueuedCount(1);

    // A device that this person used before still opens the door. A stranger cannot lock them out.
    $device = Device::query()->create(['user_id' => $user->id, 'name' => 'Mine', 'last_seen_at' => now()]);
    $this->withCookie(Devices::COOKIE, $device->id)->withSession(['sign_in' => ['email' => $user->email, 'proved' => [], 'step' => 'password']]);
    $this->post('/login/answer', ['answer' => 'password'])->assertRedirect('/dashboard');
});

it('skips the second step on a trusted device, and asks again before money, bank details or access', function (): void {
    ($this->on)('access.trust');
    $user = ($this->agent)();
    ($this->first)($user);
    expect($this->get('/login')->inertiaProps('now.trust'))->toBe(30);
    $this->post('/login/answer', ['answer' => 'password', 'trust' => true])->assertRedirect('/dashboard');
    $device = Device::query()->where('user_id', $user->id)->sole();
    expect($device->isTrusted())->toBeTrue();
    // Both proofs were given a moment ago.
    $this->put('/account/two-step', ['on' => true])->assertRedirect();
    $this->post('/sign-out');

    $this->withCookie(Devices::COOKIE, $device->id);
    ($this->first)($user);
    $this->assertAuthenticatedAs($user);
    $this->put('/account/password', ['password' => 'three-long-words'])->assertRedirect('/account/confirm');
    // And an email code alone does not answer that.
    expect($this->get('/account/confirm')->inertiaProps('canEmail'))->toBeFalse();
    $this->post('/account/confirm/send')->assertNotFound();
    $this->post('/account/confirm', ['way' => 'password', 'answer' => 'password'])->assertSessionHasNoErrors();
    $this->put('/account/password', ['password' => 'three-long-words'])->assertSessionHasNoErrors();
    $this->post('/sign-out');

    // After 30 days it asks again.
    $this->travel(31)->days();
    ($this->first)($user);
    $this->assertGuest();
});

it('stops trusting every other device when the password changes', function (): void {
    $user = ($this->agent)();
    $old = Device::query()->create(['user_id' => $user->id, 'name' => 'Old', 'last_seen_at' => now(), 'trusted_until' => now()->addDays(9)]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->put('/account/password', ['password' => 'three-long-words']);
    expect($old->refresh()->isTrusted())->toBeFalse();
});

it('does not count "keep me signed in" as proof before a sensitive change', function (): void {
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email]);
    $cookies = $this->post('/login/answer', ['answer' => lastCode($user->email), 'remember' => true])->headers->getCookies();
    $kept = collect($cookies)->first(fn ($cookie): bool => str_starts_with($cookie->getName(), 'remember_web'));
    $device = Device::query()->sole();

    // The session is over, and only the cookies are left.
    $this->app['session']->flush();
    $this->app['auth']->forgetGuards();
    $this->withUnencryptedCookie($kept->getName(), $kept->getValue())->withCookie(Devices::COOKIE, $device->id)->get('/account/security')->assertOk();
    $this->put('/account/password', ['password' => 'three-long-words'])->assertRedirect('/account/confirm');
});

it('asks "Was this you?", and No signs everyone out and locks the account', function (): void {
    ($this->on)('access.was-this-you');
    $user = User::factory()->create();
    $mine = Device::query()->create(['user_id' => $user->id, 'name' => 'Safari on iPhone', 'last_seen_at' => now()->subDay(), 'trusted_until' => now()->addDays(9)]);
    $this->travel(1)->minutes();
    ($this->first)($user);
    $letter = ($this->letter)($user)->letter;
    expect($letter->subject)->toBe('Was this you?');
    $link = parse_url((string) $letter->link, PHP_URL_PATH);
    $theirs = Device::query()->whereKeyNot($mine->id)->sole();
    $user->passkeys()->create(['name' => 'Thief', 'credential_id' => 'y', 'credential' => ['x' => 1]]);
    $this->flushSession();
    $this->app['auth']->forgetGuards();

    // A mail program that opens the link changes nothing.
    $this->get($link)->assertOk();
    expect($user->refresh()->locked_at)->toBeNull();

    $this->post($link, ['yes' => false])->assertRedirect($link);
    $user->refresh();
    expect($user)->locked_at->not->toBeNull()->password->toBeNull()->and($user->passkeys()->count())->toBe(0);
    expect(Device::query()->whereNull('ended_at')->count())->toBe(0)->and($mine->refresh()->isTrusted())->toBeFalse()->and($theirs->refresh()->answer)->toBe('no');
    $this->assertDatabaseHas('security_signs', ['what' => 'not-me', 'user_id' => $user->id]);
    // "No" stays.
    $this->post($link, ['yes' => true]);
    expect($theirs->refresh()->answer)->toBe('no');

    // Only a code by email opens it, and then the person sets up a new way in.
    ($this->first)($user);
    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->locked_at)->toBeNull();
});

it('closes the question after seven days', function (): void {
    $user = User::factory()->create();
    Device::query()->create(['user_id' => $user->id, 'name' => 'X', 'last_seen_at' => now(), 'question_hash' => hash('sha256', $token = str_repeat('a', 48)), 'asked_at' => now()->subDays(8)]);
    expect($this->get("/was-this-you/{$token}")->assertOk()->inertiaProps('device'))->toBeNull();
    $this->post("/was-this-you/{$token}", ['yes' => false])->assertNotFound();
});

it('refuses a leaked or easy password, and sends only five letters of its fingerprint', function (): void {
    ($this->on)('access.leaked-passwords');
    $user = User::factory()->create(['name' => 'Mia Tran']);
    $hash = strtoupper(sha1('correct-horse-battery'));
    Http::fake(['api.pwnedpasswords.com/*' => Http::response("0000000000000000000000000000000000A:3\r\n".substr($hash, 5).":412\r\n")]);
    $try = fn (string $password) => $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->put('/account/password', ['password' => $password]);

    $try('correct-horse-battery')->assertSessionHasErrors(['password' => 'This password is on a list that thieves use. Please choose another one.']);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5));
    $try('miatran123456')->assertSessionHasErrors(['password' => 'This is easy to guess. Three or four words that do not belong together work well.']);
    $try('aaaaaaaaaaaaaaa')->assertSessionHasErrors('password');
    $try('lemon-tractor-violin')->assertSessionHasNoErrors();
});

it('accepts a password when the list of leaked ones does not answer', function (): void {
    ($this->on)('access.leaked-passwords');
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])->put('/account/password', ['password' => 'lemon-tractor-violin'])->assertSessionHasNoErrors();
});

it('asks for a small sum after some wrong tries', function (): void {
    ($this->on)('access.puzzle');
    app(Settings::class)->set('access.puzzle-size', 8, 'test');
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email]);
    expect($this->get('/login')->inertiaProps('now.puzzle'))->toBeNull();

    foreach (range(1, 3) as $ignored) {
        $this->post('/login/answer', ['answer' => '000000']);
    }

    $puzzle = $this->get('/login')->inertiaProps('now.puzzle');
    expect($puzzle['bits'])->toBe(8);
    $code = lastCode($user->email);
    $this->post('/login/answer', ['answer' => $code])->assertSessionHasErrors(['answer' => 'Please try again.']);

    for ($answer = 0; ! Puzzle::isRight($puzzle['task'], $answer, 8); $answer++);
    $this->post('/login/answer', ['answer' => $code, 'puzzle' => ['task' => $puzzle['task'], 'answer' => $answer]])->assertRedirect('/dashboard');
    $this->post('/sign-out');

    // One sum opens one try.
    $this->withSession(['sign_in' => ['email' => $user->email, 'proved' => [], 'step' => 'password']]);
    foreach (range(1, 3) as $ignored) {
        $this->post('/login/answer', ['answer' => 'wrong']);
    }
    $this->post('/login/answer', ['answer' => 'password', 'puzzle' => ['task' => $puzzle['task'], 'answer' => $answer]])->assertSessionHasErrors(['answer' => 'Please try again.']);
});

it('makes the SRE team add more than a password', function (): void {
    $boss = staff();
    $this->actingAs($boss)->get('/admin/health')->assertOk();
    ($this->on)('access.authenticator');
    $this->get('/admin/health')->assertRedirect('/account/protect');
    ($this->withApp)($boss);
    $this->get('/admin/health')->assertOk();
});

it('opens every account with 123456 on a test server, but the SRE team only with its password too', function (): void {
    config(['access.test_code' => true, 'access.test_accounts' => ['tester@example.test']]);
    $tester = User::factory()->create(['email' => 'tester@example.test']);
    $other = User::factory()->create();
    $boss = staff();

    $this->post('/login', ['email' => $tester->email]);
    Mail::assertNothingQueued();
    $this->post('/login/answer', ['answer' => '123456'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($tester);
    $this->post('/sign-out');

    $this->post('/login', ['email' => $other->email]);
    $this->post('/login/answer', ['answer' => '123456'])->assertRedirect('/dashboard');
    $this->post('/sign-out');

    $this->post('/login', ['email' => $boss->email]);
    $this->post('/login/answer', ['answer' => '123456']);
    $this->assertGuest();
    $this->post('/login/answer', ['answer' => 'wrong'])->assertSessionHasErrors('answer');
    $this->assertGuest();
    $this->post('/login/answer', ['answer' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($boss);
    $this->post('/sign-out');

    // An account of the team without a password never opens with a code that everyone knows.
    $boss->forceFill(['password' => null])->save();
    $this->post('/login', ['email' => $boss->email]);
    $this->post('/login/answer', ['answer' => '123456'])->assertSessionHasErrors('answer');
    $this->assertGuest();
    $this->post('/login/restart');

    // Off means off, also for the list.
    config(['access.test_code' => false]);
    $this->post('/login', ['email' => $tester->email]);
    $this->post('/login/answer', ['answer' => '123456'])->assertSessionHasErrors('answer');
});

it('asks testers for one step only, also after someone added a password', function (): void {
    config(['access.test_code' => true]);
    $agent = User::factory()->create(['password' => 'a long password here']);
    app(People::class)->add($agent, Role::Agent, null, 'active');
    $this->post('/login', ['email' => $agent->email]);
    $this->post('/login/answer', ['answer' => '123456'])->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertOk();
});

it('does not start a live server while the test code is on', function (array $with, bool $starts): void {
    $run = Process::path(base_path())->env(['DB_CONNECTION' => 'pgsql', ...$with])->run(['php', 'artisan', 'route:list', '--path=login']);
    expect($run->successful())->toBe($starts);
    $starts || expect($run->output().$run->errorOutput())->toContain('SRE_TEST_CODE is on, and this is the live server');
})->with([
    'live' => [['APP_ENV' => 'production', 'SRE_TEST_CODE' => 'true'], false],
    'live by its name' => [['APP_ENV' => 'staging', 'APP_URL' => 'https://socialrealestate.ai', 'SRE_TEST_CODE' => 'true'], false],
    'live, code off' => [['APP_ENV' => 'production', 'SRE_TEST_CODE' => 'false'], true],
    'test server' => [['APP_ENV' => 'staging', 'APP_URL' => 'https://test.example.test', 'SRE_TEST_CODE' => 'true'], true],
]);
