<?php

declare(strict_types=1);

namespace App\Platform\Audit;

use App\Platform\Roles\CurrentRole;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;

/** Writes who changed what, when and why. Never pass secrets to it. */
final class Audit
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Request $request,
        // Asked for when needed: reading roles also writes history.
        private readonly Container $container,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        string $subject,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
    ): AuditEntry {
        return AuditEntry::query()->create([
            'user_id' => $this->auth->guard()->id(),
            'acting_as' => $this->container->make(CurrentRole::class)->get()?->label(),
            'action' => $action,
            'subject' => $subject,
            'before' => $before,
            'after' => $after,
            'reason' => $reason,
            'ip_address' => $this->request->ip(),
        ]);
    }
}
