<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** An agent or an agency works here after somebody said yes. Until then the page with their details says how far it is. */
final readonly class NeedsApproval
{
    private const CLOSED = ['dashboard', 'leads', 'contacts', 'campaigns', 'workflows', 'clients', 'boosts', 'social', 'results', 'reports', 'publish', 'helper'];

    private const ROLES = [Role::Agency, Role::Agent, Role::PropertyManager, Role::BuyersAgent];

    public function __construct(private CurrentRole $current, private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null || ! in_array($request->segment(1), self::CLOSED, true) || $this->settings->get('people.closed-until-yes') !== true) {
            return $next($request);
        }

        $role = $this->current->get();

        if ($role === null || $role->approved || $role->isStopped() || ! in_array($role->role, self::ROLES, true)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'This opens after your role is approved.'], 403);
        }

        $back = redirect("/checks/{$role->id}");

        // Opening the dashboard just shows how far it is. Any other press says why nothing happened.
        return $request->segment(1) === 'dashboard' ? $back : $back->with('message', 'This opens after we approve your details.');
    }
}
