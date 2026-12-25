<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Memberships;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The steps of one sign-in, kept in the session.
 *
 * A passkey is enough by itself. Otherwise a person proves one thing (a code or
 * a password), and people whose role needs it prove a second, different thing.
 * Nothing shown before the first proof tells whether an account exists.
 */
final class SignIn
{
    private const SESSION = 'sign_in';

    public function __construct(
        private readonly Request $request,
        private readonly Codes $codes,
        private readonly Messenger $messenger,
        private readonly Memberships $memberships,
    ) {}

    public function start(string $email): void
    {
        $email = Str::lower(trim($email));
        $this->put(['email' => $email, 'proved' => [], 'step' => $this->messenger->canEmail() ? 'email' : 'password']);

        if ($this->messenger->canEmail()) {
            $this->send('email');
        }
    }

    public function restart(): void
    {
        $this->request->session()->forget(self::SESSION);
    }

    /** Sends a fresh code and shows its box. */
    public function send(string $way): void
    {
        $state = $this->state();
        $user = $this->user();

        if ($way === 'email') {
            $this->codes->limit($state['email'], $this->request->ip());
            // The address of a group's account belongs to nobody who can sign in.
            str_ends_with($state['email'], '@groups.invalid') || $this->messenger->email($state['email'], $user === null
                ? $this->noAccount()
                : $this->codeLetter($user, $this->codes->make('sign-in-email', $state['email'])));
        } elseif ($state['proved'] !== [] && $user !== null && in_array('text', $this->ways($user), true)) {
            $this->codes->limit((string) $user->phone, $this->request->ip());
            $this->messenger->text((string) $user->phone, $this->codes->make('sign-in-text', $state['email']).' is your Social Real Estate code. Never share it.');
        }

        $this->put([...$state, 'step' => $way]);
    }

    public function choose(string $way): void
    {
        $way === 'password' ? $this->put([...$this->state(), 'step' => 'password']) : $this->send($way);
    }

    /** Checks what was typed. Returns the person once they have proved enough. */
    public function prove(string $answer): ?User
    {
        $state = $this->state();
        $way = $state['step'];
        $user = $this->user();
        $this->stopGuessing($state['email']);

        $right = match ($way) {
            'password' => $this->passwordIsRight($user, $answer),
            'email', 'text' => $this->codes->check("sign-in-{$way}", $state['email'], (string) preg_replace('/\D/', '', $answer)) && $user !== null,
            default => false,
        };

        if (! $right || $user === null) {
            RateLimiter::hit($this->limitKey($state['email']), 300);

            throw ValidationException::withMessages(['answer' => $way === 'password'
                ? 'That email and password do not match.'
                : 'That code is not right, or it is too old. Check it or send a new one.']);
        }

        if ($user->suspended_at !== null) {
            throw ValidationException::withMessages(['answer' => 'This account is paused. Please contact support.']);
        }

        $proved = array_values(array_unique([...$state['proved'], $way]));
        $left = array_values(array_diff($this->ways($user), $proved));

        if (count($proved) < 2 && $left !== [] && $this->needsTwoSteps($user)) {
            $this->put([...$state, 'proved' => $proved, 'step' => $left[0]]);

            if ($left[0] !== 'password') {
                $this->send($left[0]);
            }

            return null;
        }

        RateLimiter::clear($this->limitKey($state['email']));
        $this->restart();

        return $user;
    }

    /** @return array{step: string, email?: string, sentTo?: string, second?: bool, others?: list<string>} what the page shows */
    public function view(): array
    {
        if (! $this->request->session()->has(self::SESSION)) {
            return ['step' => 'start'];
        }

        $state = $this->state();
        $second = $state['proved'] !== [];
        $user = $second ? $this->user() : null;
        $ways = $user === null ? ($this->messenger->canEmail() ? ['email', 'password'] : ['password']) : $this->ways($user);

        return [
            'step' => $state['step'],
            'email' => $state['email'],
            'sentTo' => $state['step'] === 'text' ? 'the mobile ending in '.substr((string) $user?->phone, -3) : $state['email'],
            'second' => $second,
            'others' => array_values(array_diff($ways, $state['proved'], [$state['step']])),
        ];
    }

    /** @return list<string> ways this person can prove who they are, easiest first */
    private function ways(User $user): array
    {
        return array_keys(array_filter([
            'email' => $this->messenger->canEmail(),
            'text' => $user->phone_verified_at !== null && $this->messenger->canText(),
            'password' => $user->password !== null,
        ]));
    }

    private function needsTwoSteps(User $user): bool
    {
        return $user->two_step || $user->is_staff || $this->memberships->needsTwoSteps($user);
    }

    private function passwordIsRight(?User $user, string $password): bool
    {
        // Always does the same work, so timing does not tell whether an account exists.
        $hash = $user->password ?? Cache::rememberForever('sign-in:stand-in', fn (): string => Hash::make(Str::random(40)));

        return Hash::check($password, $hash) && $user?->password !== null;
    }

    private function stopGuessing(string $email): void
    {
        if (RateLimiter::tooManyAttempts($this->limitKey($email), 6)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($this->limitKey($email)) / 60));

            throw ValidationException::withMessages(['answer' => "Too many tries. Please wait {$minutes} ".Str::plural('minute', $minutes).' and try again.']);
        }
    }

    private function limitKey(string $email): string
    {
        return 'sign-in:'.sha1($email.'|'.$this->request->ip());
    }

    private function user(): ?User
    {
        return User::query()->where('email', $this->state()['email'])->where('is_group', false)->first();
    }

    /** @return array{email: string, proved: list<string>, step: string} */
    private function state(): array
    {
        return $this->request->session()->get(self::SESSION)
            ?? throw ValidationException::withMessages(['answer' => 'Please start again.'])->redirectTo('/login');
    }

    /** @param array{email: string, proved: list<string>, step: string} $state */
    private function put(array $state): void
    {
        $this->request->session()->put(self::SESSION, $state);
    }

    private function codeLetter(User $user, string $code): Letter
    {
        return new Letter(
            subject: "{$code} is your sign-in code",
            title: 'Your sign-in code',
            firstName: $user->firstName(),
            lines: ['Enter this code to sign in. It works once, for 10 minutes.'],
            code: $code,
            note: 'If you did not ask for this, you can ignore it. We will never ask you for this code.',
        );
    }

    private function noAccount(): Letter
    {
        return new Letter(
            subject: 'Join Social Real Estate',
            title: 'You do not have an account yet',
            firstName: 'there',
            lines: ['Someone used this email to sign in, but it has no account. If it was you, you can join in about a minute.'],
            button: 'Join now', link: url('/join'),
            note: 'If it was not you, you can ignore this email.',
        );
    }
}
