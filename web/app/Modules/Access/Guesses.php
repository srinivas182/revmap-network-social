<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stops guessing, in two lanes. One counts an account from one address. The other counts an account from every address in the
 * world, so nobody gets more tries by moving. A device that this person used before has its own lane: strangers cannot lock them out.
 */
final class Guesses
{
    private const HERE = 6;

    private const HERE_SECONDS = 300;

    private const DEVICE = 10;

    private const DEVICE_SECONDS = 900;

    public function __construct(private readonly Request $request, private readonly Settings $settings, private readonly Watch $watch, private readonly Messenger $messenger) {}

    /** Call before an answer is read. */
    public function stop(string $email, ?User $user): void
    {
        $device = $this->device($user);

        if ($device === null && $this->watch->isClosed((string) $this->request->ip())) {
            $this->watch->note(Sign::Blocked, $email, $user);

            throw ValidationException::withMessages(['answer' => 'Too many tries came from your network. Please wait an hour, or use a device that you signed in with before.']);
        }

        $lanes = $device === null
            ? [[$this->here($email), self::HERE], [$this->everywhere($email), (int) $this->settings->get('access.account-tries')]]
            : [["sign-in-device:{$device}", self::DEVICE]];

        foreach ($lanes as [$key, $most]) {
            if (RateLimiter::tooManyAttempts($key, $most)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
                $this->watch->note(Sign::Blocked, $email, $user);
                $key === $this->everywhere($email) && $user !== null && $this->tell($user);

                throw ValidationException::withMessages(['answer' => "Too many tries. Please wait {$minutes} ".Str::plural('minute', $minutes).' and try again.']);
            }
        }
    }

    public function wrong(string $email, ?User $user): void
    {
        $device = $this->device($user);

        if ($device === null) {
            RateLimiter::hit($this->here($email), self::HERE_SECONDS);
            RateLimiter::hit($this->everywhere($email), 60 * (int) $this->settings->get('access.account-minutes'));
        } else {
            RateLimiter::hit("sign-in-device:{$device}", self::DEVICE_SECONDS);
        }

        $this->watch->note(Sign::Wrong, $email, $user);
    }

    /** After a full sign-in. The count of the whole world stays, because an attack may still go on. */
    public function clear(string $email, User $user): void
    {
        RateLimiter::clear($this->here($email));
        RateLimiter::clear('sign-in-device:'.$this->device($user));
    }

    public function tries(string $email): int
    {
        return max((int) RateLimiter::attempts($this->here($email)), (int) RateLimiter::attempts($this->everywhere($email)));
    }

    private function device(?User $user): ?string
    {
        return $user === null ? null : Device::known($user, $this->request)?->id;
    }

    private function here(string $email): string
    {
        return 'sign-in:'.sha1($email.'|'.$this->request->ip());
    }

    private function everywhere(string $email): string
    {
        return 'sign-in-account:'.sha1($email);
    }

    /** Once a day at most, so an attack does not fill the inbox. */
    private function tell(User $user): void
    {
        if (RateLimiter::attempt("sign-in-told:{$user->id}", 1, fn (): bool => true, 86400) !== false) {
            $this->messenger->email($user->email, new Letter(
                subject: 'We stopped someone at your account', title: 'We stopped someone at your account', firstName: $user->firstName(),
                lines: ['Someone typed the wrong code or password for your account many times. They did not get in.', 'You can still sign in with your face or fingerprint, or on a device that you used before.'],
                button: 'Open Security', link: url('/account/security'),
                key: 'access.stopped',
            ));
        }
    }
}
