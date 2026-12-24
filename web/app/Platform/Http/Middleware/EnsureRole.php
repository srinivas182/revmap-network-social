<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Platform\Roles\CurrentRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use as role:agent,agency. Another role sees "not found". */
final class EnsureRole
{
    public function __construct(private readonly CurrentRole $current) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(in_array($this->current->get()?->role->value, $roles, true), 404);

        return $next($request);
    }
}
