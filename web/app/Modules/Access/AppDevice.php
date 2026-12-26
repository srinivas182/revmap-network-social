<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Finds out who uses the app, from the token on their phone. Ending a device on the Security page ends it here at once. */
final readonly class AppDevice
{
    /** Someone who has not opened the app for this long signs in again. */
    private const DAYS = 180;

    /** Open while someone still has to protect the account. */
    private const ALWAYS = ['api/v1/start', 'api/v1/me', 'api/v1/sign-out', 'api/v1/role', 'api/v1/account/close'];

    public function __construct(private Devices $devices, private Memberships $memberships, private AuthFactory $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token === null || $token === '') {
            return $next($request);
        }

        $device = Device::query()->where('token_hash', hash('sha256', $token))->whereNull('ended_at')->first();
        $user = $device === null ? null : User::query()->whereKey($device->user_id)->first();

        if ($device === null || $user === null || $user->suspended_at !== null || $device->last_seen_at->lt(now()->subDays(self::DAYS))) {
            return new JsonResponse(['message' => $user?->suspended_at !== null ? 'This account is paused. Please contact support.' : 'Please sign in again.', 'code' => 'signed-out'], 401);
        }

        if ($device->last_seen_at->lt(now()->subMinutes(5))) {
            $device->update(['last_seen_at' => now(), 'ip_address' => $request->ip()]);
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        $this->auth->guard('web')->setUser($user);
        $request->attributes->set('device', $device->id);
        $request->session()->put('device', $device->id);

        if (! $request->is(self::ALWAYS) && self::mustProtect($user, $this->devices, $this->memberships)) {
            return new JsonResponse(['message' => 'Protect your account on the website first. It takes one minute.', 'code' => 'protect'], 403);
        }

        return $next($request);
    }

    public static function mustProtect(User $user, Devices $devices, Memberships $memberships): bool
    {
        return ! TestCode::isOneStep($user) && ($devices->mustAdd($user) || (! $devices->hasStrongSignIn($user) && ($user->is_staff || $memberships->needsTwoSteps($user))));
    }
}
