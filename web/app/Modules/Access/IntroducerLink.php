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

    /** Somebody else whose link was opened later. The person who joins can say that it was them. */
    public const LATER = 'sre_introducer_later';

    public function __invoke(Request $request, string $code): RedirectResponse
    {
        $code = Str::upper($code);
        $role = (string) $request->string('role');
        $response = redirect(preg_match('/^[a-z-]{4,20}$/', $role) === 1 ? "/join?role={$role}" : '/join');

        if (! User::query()->where('share_code', $code)->exists()) {
            return $response;
        }

        // The first introducer keeps the credit, unless the person who joins says that it was the other one.
        return match (true) {
            ! $request->hasCookie(self::COOKIE) => $response->withCookie(cookie(self::COOKIE, $code, 90 * 1440, sameSite: 'lax')),
            $request->cookie(self::COOKIE) === $code => $response->withoutCookie(self::LATER),
            default => $response->withCookie(cookie(self::LATER, $code, 90 * 1440, sameSite: 'lax')),
        };
    }
}
