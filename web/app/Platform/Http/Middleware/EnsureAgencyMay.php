<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Use as agency-may:listings.by-agency. HQ decides in Settings if the office does this, or only the agent. */
final readonly class EnsureAgencyMay
{
    public function __construct(private CurrentRole $current, private Settings $settings) {}

    public static function is(CurrentRole $current, Settings $settings, string $key): bool
    {
        return self::isRole($current->get()?->role, $settings, $key);
    }

    public static function isRole(?Role $role, Settings $settings, string $key): bool
    {
        return ! in_array($role, [Role::Agency, Role::Staff], true) || $settings->get($key) !== false;
    }

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $key): Response
    {
        if (self::is($this->current, $this->settings, $key)) {
            return $next($request);
        }

        $words = 'SRE lets only the agent do this. Sign in as the agent of the property, or ask SRE.';

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['message' => $words], 403) : redirect()->back(fallback: '/dashboard')->with('message', $words)->with('tone', 'bad');
    }
}
