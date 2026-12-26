<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Signing in and joining with an account at another company.
 *
 * It opens an account only when we linked the two before, or when the company itself looks after the email address.
 * Otherwise the person proves the email with a code once, and then the two are linked.
 */
final class OtherAccounts
{
    private const TRIP = 'other_account_trip';

    private const FOUND = 'other_account';

    private const MINUTES = 15;

    public function __construct(private readonly Request $request, private readonly Credentials $credentials, private readonly Features $features, private readonly Audit $audit, private readonly Devices $devices) {}

    /** @return list<array{key: string, label: string}> the ones people can use now */
    public function open(): array
    {
        return array_values(array_map(fn (Provider $one): array => ['key' => $one->value, 'label' => $one->label()], array_filter(Provider::cases(), fn (Provider $one): bool => $this->keys($one) !== null)));
    }

    /** Where the browser goes. What comes back must carry the same secret number. */
    public function door(Provider $provider, ?string $role): string
    {
        $keys = $this->keys($provider) ?? abort(404);
        $trip = ['provider' => $provider->value, 'state' => Str::random(40), 'verifier' => Str::random(64), 'role' => $role, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()];
        $this->request->session()->put(self::TRIP, $trip);
        $ask = ['client_id' => $keys['client_id'], 'redirect_uri' => $this->back($provider), 'response_type' => 'code', 'scope' => $provider->scope(), 'state' => $trip['state']];

        if ($provider === Provider::Google) {
            $ask += ['code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $trip['verifier'], true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'prompt' => 'select_account'];
        }

        return $provider->door().'?'.http_build_query($ask);
    }

    /** @return array{provider: string, subject: string, name: string, email: string|null, sure: bool, role: string|null, until: int}|null who came back, or null when something is not right */
    public function meet(Provider $provider): ?array
    {
        $trip = $this->request->session()->pull(self::TRIP);
        $keys = $this->keys($provider);
        $code = $this->request->query('code');
        $state = $this->request->query('state');

        if (! is_array($trip) || $keys === null || ! is_string($code) || ! is_string($state) || $trip['provider'] !== $provider->value || $trip['until'] < now()->getTimestamp() || ! hash_equals($trip['state'], $state)) {
            return null;
        }

        try {
            $token = Http::timeout(10)->acceptJson()->asForm()->post($provider->exchange(), [
                'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->back($provider), 'client_id' => $keys['client_id'], 'client_secret' => $keys['client_secret'],
                ...($provider === Provider::Google ? ['code_verifier' => $trip['verifier']] : []),
            ])->json('access_token');

            if (! is_string($token)) {
                return null;
            }

            $person = Http::timeout(10)->acceptJson()->withToken($token)->get($provider->person(), $provider === Provider::Facebook ? ['fields' => 'id,name,email', 'appsecret_proof' => hash_hmac('sha256', $token, $keys['client_secret'])] : []);
        } catch (ConnectionException) {
            return null;
        }

        $subject = $person->json('sub') ?? $person->json('id');
        $email = $person->json('email');
        $email = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? Str::lower($email) : null;

        if (! $person->successful() || ! is_scalar($subject) || (string) $subject === '') {
            return null;
        }

        $found = [
            'provider' => $provider->value, 'subject' => (string) $subject, 'email' => $email, 'sure' => $provider->isSure($email, $person->json('email_verified'), $person->json('hd')),
            // A name from outside follows the same rule as one that is typed.
            'name' => Str::limit(trim((string) preg_replace('/[<>:\/]+/u', ' ', is_string($person->json('name')) ? $person->json('name') : '')), 80, ''),
            'role' => $trip['role'], 'until' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ];
        $this->request->session()->put(self::FOUND, $found);

        return $found;
    }

    /** @param array{provider: string, subject: string, email: string|null, sure: bool} $found */
    public function owner(array $found): ?User
    {
        $known = OtherAccount::query()->with('user')->where(['provider' => $found['provider'], 'subject' => $found['subject']])->first()?->user;

        return $known ?? ($found['sure'] ? User::query()->where('email', $found['email'])->where('is_group', false)->first() : null);
    }

    /** @return array{provider: string, subject: string, name: string, email: string|null, sure: bool, role: string|null, until: int}|null */
    public function waiting(): ?array
    {
        /** @var array{provider: string, subject: string, name: string, email: string|null, sure: bool, role: string|null, until: int}|null $found */
        $found = $this->request->session()->get(self::FOUND);

        return $found !== null && $found['until'] >= now()->getTimestamp() ? $found : null;
    }

    public function forget(): void
    {
        $this->request->session()->forget(self::FOUND);
    }

    /** After the person proved who they are, the account they came with opens this one too. */
    public function link(User $user, bool $isNew = false): void
    {
        $found = $this->waiting();
        $this->forget();

        if ($found === null || (! $isNew && $found['email'] !== Str::lower($user->email)) || OtherAccount::query()->where(['provider' => $found['provider'], 'subject' => $found['subject']])->exists()) {
            return;
        }

        OtherAccount::query()->updateOrCreate(['user_id' => $user->id, 'provider' => $found['provider']], ['subject' => $found['subject']]);
        $this->audit->record('person.other-account-added', 'user:'.$user->id, after: ['with' => $found['provider']]);
        $isNew || $this->devices->changed($user, 'Your '.Provider::from($found['provider'])->label().' account can now sign in to your account.');
    }

    /** @return list<array{key: string, label: string, since: string|null}> */
    public function of(User $user): array
    {
        return array_values(OtherAccount::query()->where('user_id', $user->id)->orderBy('provider')->get()->map(fn (OtherAccount $one): array => ['key' => $one->provider, 'label' => Provider::from($one->provider)->label(), 'since' => $one->created_at?->toIso8601String()])->all());
    }

    public function drop(User $user, Provider $provider): void
    {
        OtherAccount::query()->where(['user_id' => $user->id, 'provider' => $provider->value])->delete() === 0
            || $this->audit->record('person.other-account-removed', 'user:'.$user->id, after: ['with' => $provider->value]);
    }

    private function back(Provider $provider): string
    {
        return url("/sign-in-with/{$provider->value}/back");
    }

    /** @return array<string, string>|null */
    private function keys(Provider $provider): ?array
    {
        return $this->features->enabled('access.other-accounts', null) ? $this->credentials->for($provider->service()) : null;
    }
}
