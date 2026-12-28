<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class MailboxModule extends Module
{
    public function key(): string
    {
        return 'mailbox';
    }

    public function name(): string
    {
        return 'SRE Mail';
    }

    public function description(): string
    {
        return 'Mail between members, inside SRE: inbox, sent, drafts, spam and trash, with copies and files. Nothing goes to an outside address. Choose "Only these" to give it to some roles, agencies or people.';
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return [new MenuItem('Reported mail', '/admin/mail-reports', 'sremail', 27, StaffArea::Support)];
        }

        return app(Features::class)->enabled('module.mailbox', auth()->user()) ? [new MenuItem('SRE Mail', '/mail', 'sremail', 13)] : [];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [Clean::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('mailbox:clean')->dailyAt('03:45')->onOneServer();
    }

    public function boot(): void
    {
        // Whether other pages show an Email button, and the number beside the menu line.
        Inertia::share('mailNews', fn (): ?int => ($user = auth()->user()) !== null && ! $user->is_staff && app(Features::class)->enabled('module.mailbox', $user) ? app(Letters::class)->unread($user->id) : null);
    }

    public function work(): string
    {
        return MailboxWork::class;
    }
}
