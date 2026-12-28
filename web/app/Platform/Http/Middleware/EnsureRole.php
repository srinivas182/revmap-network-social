<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\RightRole;
use App\Platform\Roles\RoleContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Use as role:agent,agency. Someone without one of these roles sees "not found".
 * Someone who has the role but is using another one is not sent away: a link opens in the right role by itself.
 * A role that SRE never approved can look and prepare, and change nothing. Add "early" where it may prepare something.
 */
final readonly class EnsureRole
{
    public const EARLY = 'early';

    public function __construct(private CurrentRole $current, private RightRole $right) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $roles = array_values($roles);
        $now = $this->current->get();

        if ($now?->isStopped()) {
            return $request->is('api/*') || $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['message' => RoleContext::STOPPED_WORDS, 'code' => 'role-paused'], 403) : redirect('/roles')->with('message', RoleContext::STOPPED_WORDS);
        }

        $fits = $now !== null && (in_array(RightRole::ANY, $roles, true) || in_array($now->role->value, $roles, true));

        if (! $user instanceof User || count($this->current->all($user)) < 2 || ! $this->right->isOn($user)) {
            abort_unless($fits, 404);

            return $this->mayChange($request, $now, $roles) ? $next($request) : $this->wait($request);
        }

        if (! $request->isMethod('GET')) {
            return match (true) {
                ! $fits => $this->otherRole($request, $user, $roles),
                $this->mayChange($request, $now, $roles) => $next($request),
                default => $this->wait($request),
            };
        }

        if (! $this->isOpening($request)) {
            abort_unless($fits, 404);

            return $next($request);
        }

        return $this->open($request, $next, $user, $now, $fits, $roles);
    }

    /** @param list<string> $roles */
    private function open(Request $request, Closure $next, User $user, ?RoleContext $now, bool $fits, array $roles): Response
    {
        $first = null;

        foreach ($this->right->fits($user, '/'.ltrim($request->path(), '/'), $roles) as $one) {
            $isNow = $one->id === $now?->id;
            // The page shows this at the top, so the words have to be there before it is made.
            $isNow || $request->session()->now('message', "Opened as {$one->label()}".($one->agencyName === null ? '' : ", {$one->agencyName}").'.');
            $response = $this->current->as($one, fn (): Response => $next($request));

            if (! in_array($response->getStatusCode(), [403, 404], true)) {
                $isNow || $this->current->switchTo($user, $one->id);

                return $response;
            }

            $request->session()->forget('message');
            $first ??= $response;
        }

        return $first ?? ($fits ? $next($request) : abort(404));
    }

    /**
     * A press on a page that was open while the role changed in another tab.
     *
     * @param  list<string>  $roles
     */
    private function otherRole(Request $request, User $user, array $roles): Response
    {
        $one = array_values(array_filter($this->current->all($user), fn (RoleContext $held): bool => ! $held->isStopped() && in_array($held->role->value, $roles, true)))[0] ?? abort(404);
        $words = "This needs your {$one->label()} role, and you are using another one now. Nothing was changed.";

        return $request->expectsJson() || $request->is('api/*') ? response()->json(['message' => $words, 'code' => 'other-role'], 409) : back()->with('message', $words);
    }

    /** @param list<string> $roles */
    private function mayChange(Request $request, ?RoleContext $now, array $roles): bool
    {
        return $request->isMethod('GET') || $now?->wasApproved === true || in_array(self::EARLY, $roles, true);
    }

    private function wait(Request $request): Response
    {
        $words = 'This opens after we approve your details.';

        return $request->is('api/*') || $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['message' => $words, 'code' => 'not-approved'], 403) : back()->with('message', $words);
    }

    /** A person opened this page. Not a page that refreshes itself, looks ahead, or sits inside another site. */
    private function isOpening(Request $request): bool
    {
        return ! $request->is('api/*') && ! $request->header('X-Inertia-Partial-Component')
            && ! str_contains((string) ($request->header('Purpose') ?? $request->header('Sec-Purpose')), 'prefetch')
            && ($request->header('X-Inertia') || ! $request->expectsJson() && in_array($request->header('Sec-Fetch-Dest', 'document'), ['document', 'empty'], true));
    }
}
