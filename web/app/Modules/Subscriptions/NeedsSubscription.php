<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Free days over and nothing paid: the work pages of an agent wait. Buyers still get their answers, so enquiries, messages, visits and homes stay open. */
final readonly class NeedsSubscription
{
    public const CLOSED = ['dashboard', 'leads', 'contacts', 'campaigns', 'workflows', 'clients', 'boosts', 'social', 'moments', 'results', 'reports', 'publish', 'helper'];

    public function __construct(private Subscriptions $subscriptions, private CurrentRole $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! in_array($request->segment(1), self::CLOSED, true) || ($role = $this->current->get()) === null || ! $this->subscriptions->isLocked($user, $role)) {
            return $next($request);
        }

        $words = $this->subscriptions->isCovered($role) ? 'The subscription of your agency has ended. The owner can start it again.' : ($this->subscriptions->of($user, $role)?->started_on === null ? 'Choose monthly or yearly to start. Your work pages open as soon as it is paid.' : 'Your subscription has ended. Choose monthly or yearly to go on.');

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['message' => $words], 402) : redirect('/subscription')->with('message', $words)->with('tone', 'bad');
    }
}
