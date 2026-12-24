<?php

declare(strict_types=1);

namespace App\Platform\Api;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use as shape:HomesShape. A page of the website may change; the app keeps its own fixed words. */
final readonly class AppShape
{
    public function __construct(private Container $container) {}

    /** @param class-string<Shape> $shape */
    public function handle(Request $request, Closure $next, string $shape): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse || ! $response->isOk()) {
            return $response;
        }

        $data = $response->getData(true);

        return new JsonResponse($this->container->make($shape)->of($data['props'] ?? $data));
    }
}
