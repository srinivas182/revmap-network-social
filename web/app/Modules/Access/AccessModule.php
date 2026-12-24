<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Platform\Audit\Audit;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Scheduling\Schedule;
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
        return [AddStaff::class, EraseAccounts::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('accounts:erase')->dailyAt('02:40')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function features(): array
    {
        return [new Feature('access.app', 'The phone app', 'Lets the iPhone and Android app sign in and work. Off closes the app with a friendly message.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('access.app-oldest', 'Oldest version of the app that may be used', 'People with an older one are asked to update. Raise it only when an old version is not safe.', 'text', '1.0.0', ['regex:/^\d+\.\d+\.\d+$/']),
            new SettingDefinition('access.app-apple', 'Apple team number', 'Ten letters and numbers from the Apple developer account. With it, a link to a home opens in the iPhone app.', 'text', '', ['nullable', 'regex:/^[A-Z0-9]{10}$/']),
            new SettingDefinition('access.app-android', 'Android signing key (SHA-256)', 'From Google Play, under App signing. With it, a link to a home opens in the Android app. Put a comma between two.', 'text', '', ['nullable', 'regex:/^[0-9A-F]{2}(:[0-9A-F]{2}){31}(,\s*[0-9A-F]{2}(:[0-9A-F]{2}){31})*$/']),
        ];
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
