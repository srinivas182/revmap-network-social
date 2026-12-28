<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Keeps a list of signed-in devices, so a person can end any of them. */
final class Devices implements AccountGuard
{
    public const COOKIE = 'sre_device';

    private const DAYS = 400;

    public function __construct(private readonly Messenger $messenger, private readonly Audit $audit, private readonly SecondProofs $proofs, private readonly Watch $watch, private readonly Features $features, private readonly Settings $settings) {}

    public function remember(User $user, Request $request): void
    {
        $isFirst = ! Device::query()->where('user_id', $user->id)->exists();
        $device = Device::known($user, $request);
        $isNew = $device === null;

        $device ??= new Device(['user_id' => $user->id]);
        $device->fill([
            'name' => self::describe((string) $request->userAgent()),
            'ip_address' => $request->ip(),
            'country' => $this->watch->country($request) ?? $device->country,
            'last_seen_at' => now(),
            'ended_at' => null,
        ])->save();

        $request->session()->put('device', $device->id);
        Cookie::queue(Cookie::make(self::COOKIE, $device->id, self::DAYS * 1440, httpOnly: true, sameSite: 'lax'));

        if ($isNew && ! $isFirst) {
            $this->watch->note($this->isNewPlace($user, $device) ? Sign::NewPlace : Sign::NewDevice, $user->email, $user, ['device' => $device->name, 'country' => $device->country]);
            $this->warn($user, $device);
        }
    }

    /** A phone gets its own token, shown once. We keep only a hash, so nobody can take it from the database. */
    public function openApp(User $user, string $name, ?string $address): string
    {
        $isFirst = ! Device::query()->where('user_id', $user->id)->exists();
        $token = Str::random(64);
        $device = Device::query()->create(['user_id' => $user->id, 'name' => "SRE app on {$name}", 'ip_address' => $address, 'last_seen_at' => now(), 'token_hash' => hash('sha256', $token)]);
        $isFirst || $this->warn($user, $device);
        $user->forceFill(['last_seen_at' => now(), 'closes_at' => null, 'locked_at' => null])->saveQuietly();
        $this->audit->record('person.signed-in', 'user:'.$user->id, after: ['with' => $device->name]);

        return $token;
    }

    public function live(array $ids): array
    {
        return array_values(Device::query()->whereKey($ids)->whereNull('ended_at')->pluck('id')->all());
    }

    /** The person says that a sign-in was not theirs. Everything that the stranger may know or have added stops working. */
    public function refuse(User $user, Device $device): void
    {
        DB::transaction(function () use ($user, $device): void {
            $device->update(['answer' => 'no']);
            $user->passkeys()->where('created_at', '>=', $device->created_at)->delete();
            OtherAccount::query()->where('user_id', $user->id)->delete();

            if ($this->proofs->appSince($user)?->gte($device->created_at)) {
                $this->proofs->dropApp($user);
                $this->proofs->dropCodes($user);
            }

            $user->forceFill(['password' => null, 'locked_at' => now()])->save();
            $this->signOutEverywhere($user);
            $this->audit->record('person.not-me', 'user:'.$user->id, after: ['device' => $device->name]);
        });

        $this->watch->note(Sign::NotMe, $user->email, $user, ['device' => $device->name, 'country' => $device->country]);
        $this->messenger->email($user->email, new Letter(
            subject: 'We locked your account to keep it safe', title: 'Your account is locked', firstName: $user->firstName(),
            lines: ['You told us that a sign-in was not you. We signed out every device and removed your password.', 'Sign in again with a code by email, and set up a new way to sign in. If someone can read your email, change the password of your email first.'],
            button: 'Sign in again', link: url('/login'),
            key: 'access.locked',
        ));
    }

    /** Tells the person that the way they sign in has changed. It cannot be switched off. */
    public function changed(User $user, string $what): void
    {
        $this->messenger->email($user->email, new Letter(
            subject: 'Your sign-in has changed', title: 'Your sign-in has changed', firstName: $user->firstName(),
            lines: [$what, 'If this was you, there is nothing to do. If not, open Security now and sign out every device.'],
            button: 'Open Security', link: url('/account/security'),
            key: 'access.changed',
        ));
    }

    private function isNewPlace(User $user, Device $device): bool
    {
        $before = $device->country === null ? collect() : Device::query()->where('user_id', $user->id)->whereKeyNot($device->id)->whereNotNull('country')->distinct()->pluck('country');

        return $before->isNotEmpty() && ! $before->contains($device->country);
    }

    private function warn(User $user, Device $device): void
    {
        if ($this->features->enabled('access.was-this-you', $user)) {
            $token = Str::random(48);
            $device->update(['question_hash' => hash('sha256', $token), 'asked_at' => now()]);
            $place = $device->country === null ? '' : ' in '.\Locale::getDisplayRegion('-'.$device->country, 'en');
            $this->messenger->email($user->email, new Letter(
                subject: 'Was this you?', title: 'Was this you?', firstName: $user->firstName(),
                lines: ["Someone signed in to your account with {$device->name}{$place}, on ".now('Australia/Melbourne')->format('j F \a\t g:i a').' Melbourne time.', 'Press the button and choose Yes or No. If it was not you, we sign out every device and lock your account at once.'],
                button: 'Yes or No', link: url("/was-this-you/{$token}"), note: 'The button works for 7 days. We will never ask you for a code or a password by email.',
                key: 'access.was-this-you',
            ));

            return;
        }

        $this->messenger->email($user->email, new Letter(
            subject: 'New sign-in to your account',
            title: 'New sign-in',
            firstName: $user->firstName(),
            lines: ["Someone signed in with {$device->name}. If this was you, there is nothing to do."],
            button: 'This was not me', link: url('/account/security'),
            key: 'access.new-device',
        ));
    }

    public function end(User $user, string $id): void
    {
        $device = Device::query()->where('user_id', $user->id)->findOrFail($id);
        $device->update(['ended_at' => now(), 'trusted_until' => null]);
        $this->rotate($user);
        $this->audit->record('device.ended', 'user:'.$user->id, after: ['device' => $device->name]);
    }

    public function signOutEverywhere(User $user, ?string $except = null): void
    {
        $others = fn () => Device::query()->where('user_id', $user->id)->when($except !== null, fn ($query) => $query->whereKeyNot($except));
        $others()->whereNotNull('trusted_until')->update(['trusted_until' => null]);
        $others()->whereNull('ended_at')->update(['ended_at' => now()]);
        $this->rotate($user);
        $this->audit->record('device.all-ended', 'user:'.$user->id);
    }

    public function signedIn(User $user): int
    {
        return Device::query()->where('user_id', $user->id)->whereNull('ended_at')->count();
    }

    public function resetSignIn(User $user): void
    {
        $user->passkeys()->delete();
        $this->proofs->dropApp($user);
        $this->proofs->dropCodes($user);
        $user->forceFill(['password' => null])->save();
        $this->signOutEverywhere($user);
    }

    public function hasStrongSignIn(User $user): bool
    {
        return $user->password !== null || $user->hasPasskeysEnabled() || $this->proofs->hasApp($user);
    }

    /** Staff can open every account, so a password is not enough for them once HQ asks for more. */
    public function mustAdd(User $user): bool
    {
        return $user->is_staff && $this->features->enabled('access.authenticator', $user) && $this->settings->get('access.team-strong') === true && ! $user->hasPasskeysEnabled() && ! $this->proofs->hasApp($user);
    }

    /** An old "keep me signed in" cookie stops working on every device. */
    private function rotate(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    public static function describe(string $agent): string
    {
        $pick = function (array $names) use ($agent): ?string {
            foreach ($names as $sign => $name) {
                if (str_contains($agent, $sign)) {
                    return $name;
                }
            }

            return null;
        };

        $browser = $pick(['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari']) ?? 'A browser';
        $system = $pick(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux']) ?? 'an unknown device';

        return "{$browser} on {$system}";
    }
}
