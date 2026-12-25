<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Http\Middleware\EnsureRecentSignIn;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Runs after every sign-in: passkey, code, password or a new account. */
final class RecordSignIn
{
    /** Set when a trusted device skipped the second proof. */
    public const SHORT = 'short-sign-in';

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

        // "Keep me signed in" and a trusted device open the account, and prove nothing new. Before money, bank details or access we ask.
        if ($this->request->attributes->get(self::SHORT) !== true && ! Auth::guard('web')->viaRemember()) {
            $this->request->session()->put(EnsureRecentSignIn::SESSION, now()->getTimestamp());
        }

        $event->user->forceFill(['last_seen_at' => now(), 'closes_at' => null, 'locked_at' => null])->saveQuietly();
        $this->audit->record('person.signed-in', 'user:'.$event->user->id);
    }
}
