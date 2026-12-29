<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Before a sensitive change, ask the person to prove who they are again after 30 minutes. */
final class EnsureRecentSignIn
{
    public const SESSION = 'auth.password_confirmed_at';

    public const AGAIN = 'auth.press_again';

    public const AGAIN_WORDS = 'Thank you, it is you. Now press the button once more. Nothing was changed yet.';

    private const SECONDS = 1800;

    /** @param string|null $minutes a page about money asks for a sign-in that is newer than usual */
    public function handle(Request $request, Closure $next, ?string $minutes = null): Response
    {
        if (now()->getTimestamp() - (int) $request->session()->get(self::SESSION, 0) < ($minutes === null ? self::SECONDS : (int) $minutes * 60)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(423, 'Please confirm it is you.');
        }

        // What they pressed is not done yet. They hear that when they are back on the page.
        $request->session()->put(self::AGAIN, ! $request->isMethod('GET'));
        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

        return redirect('/account/confirm');
    }
}
