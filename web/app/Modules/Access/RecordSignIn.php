<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/** Runs after every sign-in: passkey, code, password or a new account. */
final class RecordSignIn
{
    public function __construct(
        private readonly Devices $devices,
        private readonly Audit $audit,
        private readonly Request $request,
    ) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User || ! $this->request->hasSession()) {
            return;
        }

        $this->devices->remember($event->user, $this->request);
        $this->request->session()->put(EnsureRecentSignIn::SESSION, now()->getTimestamp());
        $event->user->forceFill(['last_seen_at' => now(), 'closes_at' => null])->saveQuietly();
        $this->audit->record('person.signed-in', 'user:'.$event->user->id);
    }
}
