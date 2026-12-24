<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Members who find an Admin address see "not found", not a hint that it exists. */
final class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->is_staff, 404);

        return $next($request);
    }
}
