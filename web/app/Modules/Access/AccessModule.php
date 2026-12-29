<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Access\Contracts\TeamProtection;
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
        return [
            new Feature('access.app', 'The phone app', 'Lets the iPhone and Android app sign in and work. Off closes the app with a friendly message.'),
            new Feature('access.authenticator', 'Authenticator app and backup codes', 'Members can add an authenticator app as their second step, and print ten codes for the day they lose their phone.'),
            new Feature('access.trust', 'Trust this device', 'After both steps, a member can skip the second one on that device for some days. Money, bank details and access always ask again.'),
            new Feature('access.was-this-you', 'Was this you? Yes or No', 'A sign-in from a new device sends an email with that question. No signs out every device and locks the account.'),
            new Feature('access.leaked-passwords', 'Refuse leaked passwords', 'A new password is compared with the public list of stolen ones. Only a small part of its fingerprint leaves our server.'),
            new Feature('access.other-accounts', 'Sign in with Google, Facebook or LinkedIn', 'Shows a button for each of the three that has its keys under Integrations. People whose role needs a second step still take it.'),
            new Feature('access.puzzle', 'Slow down machines that guess', 'After some wrong tries the browser solves a small sum before each new one. People do not notice it.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('access.app-oldest', 'Oldest version of the app that may be used', 'People with an older one are asked to update. Raise it only when an old version is not safe.', 'text', '1.0.0', ['regex:/^\d+\.\d+\.\d+$/']),
            new SettingDefinition('access.account-tries', 'Wrong tries for one account, from everywhere together', 'After that, strangers must wait. A device that the person used before still works.', 'integer', 20, ['min:10', 'max:100'], normal: [15, 50]),
            new SettingDefinition('access.account-minutes', 'Minutes that those tries count', 'Also how long strangers wait.', 'integer', 60, ['min:15', 'max:1440'], normal: [30, 240]),
            new SettingDefinition('access.trust-days', 'Days that a device is trusted', 'Then the second step is asked again.', 'integer', 30, ['min:1', 'max:90'], normal: [7, 30]),
            new SettingDefinition('access.team-strong', 'The SRE team needs more than a password', 'Everyone in the team adds a face, a fingerprint or an authenticator app. Works once Authenticator app and backup codes is on.', 'boolean', true),
            new SettingDefinition('access.puzzle-after', 'Wrong tries before the small sum', 'For one email.', 'integer', 3, ['min:1', 'max:20'], normal: [2, 6]),
            new SettingDefinition('access.puzzle-size', 'Size of the small sum', 'Each step more doubles the work. 15 takes a phone about a second.', 'integer', 15, ['min:8', 'max:20'], normal: [12, 17]),
            new SettingDefinition('access.app-apple', 'Apple team number', 'Ten letters and numbers from the Apple developer account. With it, a link to a home opens in the iPhone app.', 'text', '', ['nullable', 'regex:/^[A-Z0-9]{10}$/']),
            new SettingDefinition('access.app-android', 'Android signing key (SHA-256)', 'From Google Play, under App signing. With it, a link to a home opens in the Android app. Put a comma between two.', 'text', '', ['nullable', 'regex:/^[0-9A-F]{2}(:[0-9A-F]{2}){31}(,\s*[0-9A-F]{2}(:[0-9A-F]{2}){31})*$/']),
        ];
    }

    public function bindings(): array
    {
        return [AccountGuard::class => Devices::class, TeamProtection::class => Team::class, MobileProof::class => TextProof::class];
    }

    public function menuFor(RoleContext $role): array
    {
        return [new MenuItem('Security', '/account/security', 'security', 900)];
    }

    public function boot(): void
    {
        TestCode::refuseOnLive();
        Event::listen(Login::class, RecordSignIn::class);
        Event::listen(PasskeyRegistered::class, function (PasskeyRegistered $event): void {
            app(Audit::class)->record('person.passkey-added', 'user:'.$event->user->getKey());
            $user = User::query()->whereKey($event->user->getKey())->first();
            $user === null || app(Devices::class)->changed($user, 'A new face or fingerprint can now sign in to your account.');
        });
        Event::listen(PasskeyDeleted::class, fn (PasskeyDeleted $event) => app(Audit::class)->record('person.passkey-removed', 'user:'.$event->user->getKey()));
        Passkeys::authorizeLoginUsing(fn (Request $request, PasskeyUser $user): bool => $user instanceof User && $user->suspended_at === null && $user->locked_at === null);
    }
}
