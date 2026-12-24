<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Features\FeatureSubject;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A module that is off for this person looks as if it does not exist. */
final class EnsureModuleIsOn
{
    public function __construct(private readonly Features $features) {}

    public function handle(Request $request, Closure $next, string $switch): Response
    {
        $user = $request->user();

        // Someone whose session has ended is asked to sign in, not told "not found".
        if ($user === null && $request->is('admin/*') && $this->features->audience($switch) !== Audience::Off) {
            throw new AuthenticationException(redirectTo: route('staff.sign-in'));
        }

        abort_unless($this->features->enabled($switch, $user instanceof FeatureSubject ? $user : null), 404);

        return $next($request);
    }
}
