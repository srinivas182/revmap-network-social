<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Platform\Audit\Audit;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\RoleContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Passkeys;

/** Joining, signing in and keeping an account safe. */
final class AccessModule extends Module
{
    public function key(): string
    {
        return 'access';
    }

    public function name(): string
    {
        return 'Joining and sign-in';
    }

    public function description(): string
    {
        return 'Passkeys, codes, passwords, a second step and signed-in devices.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function commands(): array
    {
        return [AddStaff::class];
    }

    public function bindings(): array
    {
        return [AccountGuard::class => Devices::class];
    }

    public function menuFor(RoleContext $role): array
    {
        return [new MenuItem('Security', '/account/security', 'security', 900)];
    }

    public function boot(): void
    {
        Event::listen(Login::class, RecordSignIn::class);
        Event::listen(PasskeyRegistered::class, fn (PasskeyRegistered $event) => app(Audit::class)->record('person.passkey-added', 'user:'.$event->user->getKey()));
        Event::listen(PasskeyDeleted::class, fn (PasskeyDeleted $event) => app(Audit::class)->record('person.passkey-removed', 'user:'.$event->user->getKey()));
        Passkeys::authorizeLoginUsing(fn (Request $request, PasskeyUser $user): bool => $user instanceof User && $user->suspended_at === null);
    }
}
