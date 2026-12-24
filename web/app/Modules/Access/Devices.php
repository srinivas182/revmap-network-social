<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/** Keeps a list of signed-in devices, so a person can end any of them. */
final class Devices implements AccountGuard
{
    public const COOKIE = 'sre_device';

    private const DAYS = 400;

    public function __construct(private readonly Messenger $messenger, private readonly Audit $audit) {}

    public function remember(User $user, Request $request): void
    {
        $known = Device::query()->where('user_id', $user->id);
        $isFirst = ! $known->clone()->exists();
        $id = $request->cookie(self::COOKIE);
        $device = is_string($id) ? $known->clone()->whereKey($id)->first() : null;
        $isNew = $device === null;

        $device ??= new Device(['user_id' => $user->id]);
        $device->fill([
            'name' => self::describe((string) $request->userAgent()),
            'ip_address' => $request->ip(),
            'last_seen_at' => now(),
            'ended_at' => null,
        ])->save();

        $request->session()->put('device', $device->id);
        Cookie::queue(Cookie::make(self::COOKIE, $device->id, self::DAYS * 1440, httpOnly: true, sameSite: 'lax'));

        if ($isNew && ! $isFirst) {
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
        $user->forceFill(['last_seen_at' => now(), 'closes_at' => null])->saveQuietly();
        $this->audit->record('person.signed-in', 'user:'.$user->id, after: ['with' => $device->name]);

        return $token;
    }

    public function live(array $ids): array
    {
        return array_values(Device::query()->whereKey($ids)->whereNull('ended_at')->pluck('id')->all());
    }

    private function warn(User $user, Device $device): void
    {
        $this->messenger->email($user->email, new Letter(
            subject: 'New sign-in to your account',
            title: 'New sign-in',
            firstName: $user->firstName(),
            lines: ["Someone signed in with {$device->name}. If this was you, there is nothing to do."],
            button: 'This was not me', link: url('/account/security'),
        ));
    }

    public function end(User $user, string $id): void
    {
        $device = Device::query()->where('user_id', $user->id)->findOrFail($id);
        $device->update(['ended_at' => now()]);
        $this->rotate($user);
        $this->audit->record('device.ended', 'user:'.$user->id, after: ['device' => $device->name]);
    }

    public function signOutEverywhere(User $user, ?string $except = null): void
    {
        Device::query()->where('user_id', $user->id)->whereNull('ended_at')
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->update(['ended_at' => now()]);
        $this->rotate($user);
        $this->audit->record('device.all-ended', 'user:'.$user->id);
    }

    public function resetSignIn(User $user): void
    {
        $user->passkeys()->delete();
        $user->forceFill(['password' => null])->save();
        $this->signOutEverywhere($user);
    }

    public function hasStrongSignIn(User $user): bool
    {
        return $user->password !== null || $user->hasPasskeysEnabled();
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
