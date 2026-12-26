<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The steps of one sign-in, kept in the session.
 *
 * A passkey is enough by itself. Otherwise a person proves one thing (a code or
 * a password), and people whose role needs it prove a second, different thing.
 * On a device they trust, the second is asked again only before money, bank details or access.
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
        private readonly Guesses $guesses,
        private readonly Puzzle $puzzle,
        private readonly SecondProofs $proofs,
        private readonly Features $features,
        private readonly Settings $settings,
    ) {}

    /** Whoever comes back from Google, Facebook or LinkedIn is no machine that guesses, so there is no small sum. */
    public function start(string $email, bool $isPerson = false): void
    {
        $email = Str::lower(trim($email));

        if (! $isPerson) {
            $this->puzzle->check(0);
            $this->puzzle->count();
        }

        $this->put(['email' => $email, 'proved' => [], 'step' => $this->canEmail($email) ? 'email' : 'password']);

        if ($this->canEmail($email)) {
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

        if (in_array($way, ['email', 'text'], true) && TestCode::knows($state['email'])) {
            // A tester types 123456, and no email goes out.
        } elseif ($way === 'email') {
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
        // An app or a paper with codes needs no message from us, and only comes after a first proof.
        abort_if(in_array($way, ['app', 'backup'], true) && $this->state()['proved'] === [], 422);
        in_array($way, ['password', 'app', 'backup'], true) ? $this->put([...$this->state(), 'step' => $way]) : $this->send($way);
    }

    /** Checks what was typed. Returns the person once they have proved enough. */
    public function prove(string $answer): ?User
    {
        $state = $this->state();
        $way = $state['step'];
        $user = $this->user();
        $this->guesses->stop($state['email'], $user);
        $this->puzzle->check($this->guesses->tries($state['email']));
        $number = (string) preg_replace('/\D/', '', $answer);

        $right = match ($way) {
            // After "No, not me" a password may be known to someone else.
            'password' => $this->passwordIsRight($user, $answer) && $user?->locked_at === null,
            'email', 'text' => ($this->codes->check("sign-in-{$way}", $state['email'], $number) || (TestCode::knows($state['email']) && hash_equals(TestCode::CODE, $number))) && $user !== null,
            'app' => $user !== null && $state['proved'] !== [] && $this->proofs->checkApp($user, $number),
            'backup' => $user !== null && $state['proved'] !== [] && $this->proofs->useCode($user, $answer),
            default => false,
        };

        if (! $right || $user === null) {
            $this->guesses->wrong($state['email'], $user);

            throw ValidationException::withMessages(['answer' => match ($way) {
                'password' => 'That email and password do not match.',
                'app' => 'That code is not right. Wait for the next one in your app and type it.',
                'backup' => 'That code is not right, or it was used before.',
                default => 'That code is not right, or it is too old. Check it or send a new one.',
            }]);
        }

        return $this->pass($user, $state, $way);
    }

    /** Another company swears that this is the person. That counts as much as a code to their email. */
    public function vouched(User $user): ?User
    {
        $state = ['email' => Str::lower($user->email), 'proved' => [], 'step' => 'email'];
        $this->put($state);

        return $this->pass($user, $state, 'email');
    }

    public function knows(string $email): bool
    {
        return User::query()->where('email', $email)->where('is_group', false)->exists();
    }

    /** @param array{email: string, proved: list<string>, step: string} $state */
    private function pass(User $user, array $state, string $way): ?User
    {
        if ($user->suspended_at !== null) {
            throw ValidationException::withMessages(['answer' => 'This account is paused. Please contact support.'])->redirectTo('/login');
        }

        $proved = array_values(array_unique([...$state['proved'], $way]));
        $left = array_values(array_diff($this->ways($user), $proved));

        if (count($proved) < 2 && $this->needsTwoSteps($user) && ($left !== [] || $user->hasPasskeysEnabled())) {
            if (Device::known($user, $this->request)?->isTrusted() !== true || $user->locked_at !== null) {
                // With only a face or fingerprint, that is the second proof. The page shows its button.
                $this->put([...$state, 'proved' => $proved, 'step' => $left[0] ?? 'passkey']);
                in_array($left[0] ?? null, ['email', 'text'], true) && $this->send($left[0]);

                return null;
            }

            // One proof was enough here, so money, bank details and access ask again.
            $this->request->attributes->set(RecordSignIn::SHORT, true);
        }

        $way === 'backup' && $this->tellUsed($user);
        $this->guesses->clear($state['email'], $user);
        $this->restart();

        return $user;
    }

    /** @return array{step: string, email?: string, sentTo?: string, second?: bool, others?: list<string>, passkey?: bool, trust?: int, puzzle: array{task: string, bits: int}|null} what the page shows */
    public function view(): array
    {
        if (! $this->request->session()->has(self::SESSION)) {
            return ['step' => 'start', 'puzzle' => $this->puzzle->ask(0)];
        }

        $state = $this->state();
        $second = $state['proved'] !== [];
        $user = $second ? $this->user() : null;
        $ways = $user === null ? ($this->canEmail($state['email']) ? ['email', 'password'] : ['password']) : $this->ways($user);

        return [
            'step' => $state['step'],
            'email' => $state['email'],
            'sentTo' => $state['step'] === 'text' ? 'the mobile ending in '.substr((string) $user?->phone, -3) : $state['email'],
            'second' => $second,
            'others' => array_values(array_diff($ways, $state['proved'], [$state['step']])),
            'passkey' => $user?->hasPasskeysEnabled() === true,
            'trust' => $second ? $this->trustDays() : 0,
            'puzzle' => $this->puzzle->ask($this->guesses->tries($state['email'])),
        ];
    }

    public function isSecond(): bool
    {
        return $this->state()['proved'] !== [];
    }

    /** How long a device can be trusted. 0 when that is switched off. */
    public function trustDays(): int
    {
        return $this->features->enabled('access.trust', null) ? (int) $this->settings->get('access.trust-days') : 0;
    }

    /** @return list<string> ways this person can prove who they are, best first */
    private function ways(User $user): array
    {
        return array_keys(array_filter([
            'app' => $this->proofs->hasApp($user),
            'email' => $this->canEmail($user->email),
            // Someone can take over a phone number. For staff and people who hold money or details of others, a text proves nothing.
            'text' => $user->phone_verified_at !== null && $this->messenger->canText() && ! $this->isStrict($user),
            'password' => $user->password !== null && $user->locked_at === null,
            'backup' => $this->proofs->codesLeft($user) > 0,
        ]));
    }

    private function canEmail(string $email): bool
    {
        return $this->messenger->canEmail() || TestCode::knows($email);
    }

    private function isStrict(User $user): bool
    {
        return $user->is_staff || $this->memberships->needsTwoSteps($user);
    }

    private function needsTwoSteps(User $user): bool
    {
        return ! TestCode::isOneStep($user) && ($user->two_step || $this->isStrict($user));
    }

    private function tellUsed(User $user): void
    {
        $left = $this->proofs->codesLeft($user);
        $this->messenger->email($user->email, new Letter(
            subject: 'A backup code was used', title: 'A backup code was used', firstName: $user->firstName(),
            lines: ['Someone signed in to your account with one of your backup codes. '.($left === 0 ? 'It was the last one.' : "You have {$left} left."), 'If this was not you, open Security and sign out every device.'],
            button: 'Open Security', link: url('/account/security'),
            key: 'access.backup-code',
        ));
    }

    private function passwordIsRight(?User $user, string $password): bool
    {
        // Always does the same work, so timing does not tell whether an account exists.
        $hash = $user->password ?? Cache::rememberForever('sign-in:stand-in', fn (): string => Hash::make(Str::random(40)));

        return Hash::check($password, $hash) && $user?->password !== null;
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
            key: 'access.code',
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
            key: 'access.no-account',
        );
    }
}
