<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Members who find an Admin address see "not found", not a hint that it exists.
 * Use as staff, or staff:people for one part of Admin.
 */
final class EnsureStaff
{
    public function __construct(private readonly CurrentRole $current) {}

    public function handle(Request $request, Closure $next, ?string $area = null): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->is_staff, 404);

        // Opening Admin while using another role switches to Admin.
        $admin = $this->current->get()?->role === Role::Admin
            ? $this->current->get()
            : $this->current->switchTo($user, 'admin');

        abort_unless($area === null || $admin->can(StaffArea::from($area)), 403);

        return $next($request);
    }
}
