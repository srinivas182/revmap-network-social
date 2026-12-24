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
        $response = redirect('/join');

        // The first introducer keeps the credit.
        return $request->hasCookie(self::COOKIE) || ! User::query()->where('share_code', $code)->exists()
            ? $response
            : $response->withCookie(cookie(self::COOKIE, $code, 90 * 1440, sameSite: 'lax'));
    }
}
