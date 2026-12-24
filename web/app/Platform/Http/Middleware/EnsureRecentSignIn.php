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

    private const SECONDS = 1800;

    public function handle(Request $request, Closure $next): Response
    {
        if (now()->getTimestamp() - (int) $request->session()->get(self::SESSION, 0) < self::SECONDS) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(423, 'Please confirm it is you.');
        }

        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());

        return redirect('/account/confirm');
    }
}
