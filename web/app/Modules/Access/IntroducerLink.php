<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** A member's own link. Remembers who introduced a visitor for 90 days. */
final class IntroducerLink
{
    public const COOKIE = 'sre_introducer';

    public function __invoke(Request $request, string $code): RedirectResponse
    {
        $code = Str::upper($code);
        $role = (string) $request->string('role');
        $response = redirect(preg_match('/^[a-z-]{4,20}$/', $role) === 1 ? "/join?role={$role}" : '/join');

        // Whose invitation somebody opens last is who invited them. After joining nothing can change it.
        return User::query()->where('share_code', $code)->exists() ? $response->withCookie(cookie(self::COOKIE, $code, 90 * 1440, sameSite: 'lax')) : $response;
    }
}
