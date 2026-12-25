<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On every signed-in page: ends the session if this device was signed out from
 * another one or the account was suspended, and asks people whose role needs a
 * strong sign-in to set one up first.
 */
final class CheckDevice
{
    /** Pages that must stay open while the sign-in is being set up. */
    private const ALWAYS = ['account/*', 'user/passkeys*', 'passkeys/*', 'sign-out', 'join*', 'invite/*'];

    public function __construct(
        private readonly Devices $devices,
        private readonly Memberships $memberships,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $id = $request->session()->get('device');

        if ($id === null) {
            // Signed in again by the "keep me signed in" cookie.
            $this->devices->remember($user, $request);
        } else {
            $device = Device::query()->whereKey($id)->first();

            if ($device === null || $device->ended_at !== null) {
                return $this->signOut($request, 'This device was signed out. Please sign in again.');
            }

            if ($device->last_seen_at->lt(now()->subMinutes(5))) {
                $device->update(['last_seen_at' => now(), 'ip_address' => $request->ip()]);
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
            }
        }

        if ($user->suspended_at !== null) {
            return $this->signOut($request, 'This account is paused. Please contact support.');
        }

        if (! $request->is(self::ALWAYS) && $this->mustProtect($user)) {
            return self::wantsData($request) ? new JsonResponse(['message' => 'Protect your account first.'], 403) : redirect('/account/protect');
        }

        return $next($request);
    }

    private function mustProtect(User $user): bool
    {
        return AppDevice::mustProtect($user, $this->devices, $this->memberships);
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return self::wantsData($request) ? new JsonResponse(['message' => $message], 401) : redirect('/login')->with('message', $message);
    }

    /** A piece of a page that asks for data cannot read the sign-in page. */
    private static function wantsData(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }
}
