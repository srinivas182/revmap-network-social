<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use as can-do:listings. Checks what the agency lets this person do. */
final class EnsureCan
{
    public function __construct(private readonly CurrentRole $current) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($this->current->get()?->can(Permission::from($permission)) ?? false, 403);

        return $next($request);
    }
}
