<?php

declare(strict_types=1);

namespace App\Platform\Api;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Symfony\Component\HttpFoundation\Response;

/**
 * The way in for the phone app. It uses the same pages and rules as the website, so the two can never differ:
 * a page answers with its data, and a form answers with its message.
 */
final class AppDoor
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        $request->headers->set('X-Inertia', 'true');
        // Nothing is remembered between two calls. The token says who it is.
        $request->setLaravelSession(new Store('app', new ArraySessionHandler(5)));
        $response = $next($request);

        if ($response instanceof RedirectResponse) {
            $to = $response->getTargetUrl();

            return new JsonResponse(['ok' => true, 'message' => $response->getSession()?->get('message'), 'to' => str_starts_with($to, url('/')) ? (substr($to, strlen(url('/'))) ?: '/') : null]);
        }

        return $response;
    }
}
