<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** The steps of one sign-in from the app. A phone has no cookie, so it gives the number of the attempt with each step. */
final class Attempt
{
    private const MINUTES = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $given = $request->header('X-Attempt');
        $store = new Store('attempt', new CacheBasedSessionHandler(Cache::store(), self::MINUTES), is_string($given) && ctype_alnum($given) && strlen($given) === 40 ? $given : null);
        $store->start();
        $request->setLaravelSession($store);
        $response = $next($request);
        $store->save();
        $response->headers->set('X-Attempt', $store->getId());

        return $response;
    }
}
