<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Platform\Roles\CurrentRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Put on every page that publishes, invites or withdraws. */
final class EnsureApproved
{
    public function __construct(private readonly CurrentRole $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->current->get()?->approved) {
            return $next($request);
        }

        return $request->isMethod('GET')
            ? redirect('/checks')->with('message', 'Finish your checks first. This opens after approval.')
            : back()->with('message', 'This opens after we approve your details.');
    }
}
