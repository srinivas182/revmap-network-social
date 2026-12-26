<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Access\OtherAccount;
use App\Modules\Integrations\Integration;
use App\Modules\Messages\LetterMail;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Mail::fake();
    app(Features::class)->change('access.other-accounts', Audience::Everyone, 'test');

    foreach (['google', 'facebook', 'linkedin'] as $one) {
        (new Integration(['service' => "{$one}-sign-in", 'credentials' => ['client_id' => 'app', 'client_secret' => 'secret']]))->fill(['is_on' => true, 'test_ok' => true, 'tested_at' => now()])->save();
    }

    // Goes to the provider and comes back as this person.
    $this->comeBack = function (string $provider, array $person, string $role = ''): TestResponse {
        Http::fake(['*token*' => Http::response(['access_token' => 'x']), '*accessToken*' => Http::response(['access_token' => 'x']), '*' => Http::response($person)]);
        $door = (string) $this->get("/sign-in-with/{$provider}?role={$role}")->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($door, PHP_URL_QUERY), $asked);

        return $this->get("/sign-in-with/{$provider}/back?code=abc&state={$asked['state']}");
    };
    $this->google = ['sub' => '111', 'name' => 'Mia Chen', 'email' => 'mia@gmail.com', 'email_verified' => true];
});

it('joins with Google without a code, and signs in with one press after that', function (): void {
    ($this->comeBack)('google', $this->google, 'buyer')->assertRedirect('/join?role=buyer');
    $this->get('/join?role=buyer')->assertInertia(fn ($page) => $page->where('with.email', 'mia@gmail.com')->where('with.sure', true));
    $this->post('/join', ['role' => 'buyer', 'name' => 'Mia Chen', 'email' => 'mia@gmail.com', 'agree' => true])->assertRedirect();
    $this->assertAuthenticated();
    Mail::assertNothingQueued();
    $this->post('/sign-out');
    ($this->comeBack)('google', $this->google)->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs(User::query()->where('email', 'mia@gmail.com')->sole());
});

it('asks for a code when someone changes the email that Google gave', function (): void {
    ($this->comeBack)('google', $this->google, 'buyer');
    $this->post('/join', ['role' => 'buyer', 'name' => 'Mia Chen', 'email' => 'other@example.test', 'agree' => true])->assertRedirect('/join');
    $this->assertGuest();
    Mail::assertQueued(LetterMail::class);
});

it('never opens an account here on the word of a company that does not look after the email', function (string $provider, array $person): void {
    $user = User::factory()->create(['email' => 'sam@example.test']);
    ($this->comeBack)($provider, $person)->assertRedirect('/login');
    $this->assertGuest();
    expect(OtherAccount::query()->count())->toBe(0);
    $code = '';
    Mail::assertQueued(LetterMail::class, function (LetterMail $mail) use (&$code): bool {
        $code = (string) $mail->letter->code;

        return true;
    });
    $this->post('/login/answer', ['answer' => $code])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect(OtherAccount::query()->sole()->provider)->toBe($provider);
    $this->post('/sign-out');
    ($this->comeBack)($provider, $person)->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
})->with([
    'Facebook' => ['facebook', ['id' => '222', 'name' => 'Sam', 'email' => 'sam@example.test']],
    'LinkedIn' => ['linkedin', ['sub' => '333', 'name' => 'Sam', 'email' => 'sam@example.test', 'email_verified' => true]],
    'Google, for an email of someone else' => ['google', ['sub' => '444', 'name' => 'Sam', 'email' => 'sam@example.test', 'email_verified' => true]],
]);

it('keeps the second step for the team', function (): void {
    $user = User::factory()->create(['email' => 'boss@gmail.com', 'password' => 'a long password here']);
    $user->forceFill(['is_staff' => true])->save();
    ($this->comeBack)('google', ['sub' => '5', 'name' => 'Boss', 'email' => 'boss@gmail.com', 'email_verified' => true])->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login')->assertInertia(fn ($page) => $page->where('now.second', true)->where('now.step', 'password'));
});

it('refuses a paused account, a wrong number and an answer that nobody asked for', function (): void {
    User::factory()->create(['email' => 'mia@gmail.com'])->forceFill(['suspended_at' => now()])->save();
    ($this->comeBack)('google', $this->google)->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/sign-in-with/google/back?code=abc&state=guess')->assertRedirect('/login')->assertSessionHas('problem');
    $this->get('/sign-in-with/google');
    $this->get('/sign-in-with/google/back?code=abc&state=guess')->assertSessionHas('problem');
    $this->get('/sign-in-with/other')->assertNotFound();
    $this->assertGuest();
});

it('hides the buttons while the switch is off or a service has no keys', function (): void {
    $this->get('/login')->assertInertia(fn ($page) => $page->has('others', 3));
    Integration::query()->where('service', 'facebook-sign-in')->update(['is_on' => false]);
    $this->get('/login')->assertInertia(fn ($page) => $page->has('others', 2));
    $this->get('/sign-in-with/facebook')->assertNotFound();
});
