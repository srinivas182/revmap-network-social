<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RecordRequest
{
    public function __construct(private readonly RequestMetrics $metrics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('started', hrtime(true));

        return $next($request);
    }

    /** Runs after the page is sent, and never breaks it. */
    public function terminate(Request $request, Response $response): void
    {
        $started = $request->attributes->get('started');

        if ($started === null) {
            return;
        }

        rescue(fn () => $this->metrics->record(
            (int) round((hrtime(true) - $started) / 1e6),
            $response->getStatusCode() >= 500,
        ), report: false);
    }
}
