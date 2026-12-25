<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Features\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Looks at an address only after our own site did not know it, so it costs a normal page nothing. */
final readonly class OldAddress
{
    public function __construct(private OldLinks $links, private Features $features) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 404 || ! $request->isMethod('GET') || $request->expectsJson() || $request->header('X-Inertia') !== null || $request->is('admin/*', 'api/*', 'media/*', 'build/*') || ! $this->features->enabled('launch.old-links')) {
            return $response;
        }

        $to = $this->links->find($request->path());

        // The same address again would go round for ever.
        return $to === null || trim(explode('?', $to)[0], '/') === trim($request->path(), '/') ? $response : redirect($to, 301);
    }
}
