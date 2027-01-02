<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Inbox\Contracts\HelpDesk;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;

final class InboxModule extends Module
{
    /** Roles that people send enquiries to. */
    public const ASKED = [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser];

    /** Members who ask. Their questions have a page too, apart from the chats with other members. */
    public const ASK = [Role::Buyer, Role::Socialiser];

    public function key(): string
    {
        return 'inbox';
    }

    public function name(): string
    {
        return 'Messages and help';
    }

    public function description(): string
    {
        return 'Conversations between people and agents, the help centre, and the help desk of SRE.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('inbox.on', 'Messages', 'A question on a home, an agent or an advert starts a conversation. Off means answers go by email only.'),
            new Feature('support.on', 'Help centre and help desk', 'Shows the help pages and lets people ask SRE for help.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('support.hours', 'Answer help requests within this many hours', 'People see this time when they ask.', 'integer', 24, ['min:1', 'max:120']),
            new SettingDefinition('support.urgent-hours', 'Answer about safety within this many hours', 'Such as a payment trick.', 'integer', 2, ['min:1', 'max:48']),
            new SettingDefinition('support.report-hours', 'Decide about a reported message within this many hours', 'A scam can reach someone else while it waits.', 'integer', 12, ['min:1', 'max:72']),
            new SettingDefinition('inbox.new-people', 'New people that a member may write to in a day', 'Until the other one answers, one message is all. This keeps spam out.', 'integer', 10, ['min:0', 'max:200'], normal: [3, 30]),
            new SettingDefinition('inbox.keep-months', 'Keep conversations for this many months', 'Counted from the last message. Then the words and files are removed.', 'integer', 24, ['min:3', 'max:84']),
            new SettingDefinition('inbox.reply-domain', 'Domain for answers by email', 'Such as reply.socialrealestate.ai. Leave empty until Brevo receives email for it. The steps are on the Help pages page.', 'text', null, ['regex:/^[a-z0-9.-]+\.[a-z]{2,}$/']),
        ];
    }

    public function bindings(): array
    {
        return [Conversations::class => Talks::class, HelpDesk::class => Desk::class];
    }

    public function skills(): string
    {
        return InboxSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        $features = app(Features::class);

        if ($role->role === Role::Admin) {
            return $features->enabled('support.on', auth()->user()) ? [new MenuItem('Help desk', '/admin/support', 'support', 13, StaffArea::Support), new MenuItem('Help pages', '/admin/help', 'help', 26, StaffArea::Support)] : [];
        }

        // An office person without the right to answer does not see the inbox of the agency, but may ask SRE for help.
        return array_values(array_filter([$features->enabled('inbox.on', auth()->user()) || $features->enabled('support.on', auth()->user()) ? new MenuItem('Messages', '/messages', 'messages', 12) : null, $features->enabled('inbox.on', auth()->user()) && in_array($role->role, self::ASK, true) ? new MenuItem('Enquiries', '/enquiries/chats', 'enquiries', 12) : null, $features->enabled('support.on', auth()->user()) ? new MenuItem('Help', '/help', 'help', 950) : null]));
    }

    public function listeners(): array
    {
        return ['people.role-changed' => [OnRoleChanged::class]];
    }

    public function commands(): array
    {
        return [Rounds::class, Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('inbox:rounds')->everyMinute()->withoutOverlapping(5)->onOneServer();
        $schedule->command('inbox:forget')->dailyAt('03:25')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function finds(): string
    {
        return InboxFinds::class;
    }

    public function work(): string
    {
        return InboxWork::class;
    }

    public function answers(): string
    {
        return HelpAnswers::class;
    }

    public function overview(): string
    {
        return InboxOverview::class;
    }

    public function boot(): void
    {
        // A lively chat is more than a form, and far less than a program.
        RateLimiter::for('chat', fn (Request $request): Limit => Limit::perMinute(40)->by('chat|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('chat-news', fn (Request $request): Limit => Limit::perMinute(240)->by('news|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Shown beside Enquiries in the menu, and taken off the number beside Messages.
        Inertia::share('askNews', fn (): int => ($id = auth()->id()) !== null && in_array($role = app(CurrentRole::class)->get()?->role, [...self::ASKED, ...self::ASK], true) ? app(Talks::class)->unreadAsked((int) $id, in_array($role, self::ASK, true) ? Side::Asker : Side::Agent) : 0);
        Inertia::share('help', fn (): bool => app(Features::class)->enabled('support.on', auth()->user()));
    }

    public function figures(): string
    {
        return InboxFigures::class;
    }

    public function help(): string
    {
        return InboxHelp::class;
    }
}
