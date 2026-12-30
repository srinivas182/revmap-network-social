<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Contracts\ShareLinks;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Modules\Sharing\Contracts\Studio;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class SharingModule extends Module
{
    public function key(): string
    {
        return 'sharing';
    }

    public function name(): string
    {
        return 'Share links';
    }

    public function description(): string
    {
        return 'Gives each member their own link to any page, and remembers who brought each visitor.';
    }

    public function features(): array
    {
        return [new Feature('sharing.earn', 'Share and earn page', 'Good homes to share, words and pictures for a post, and what it brought.'), new Feature('sharing.today', 'Good to share today', 'New homes, open homes this Saturday, a new price, an auction today and just sold, on the Share and earn page.'), new Feature('sharing.reels', 'Reels', 'Short films from the real photos of a home, with moving words and music of our own. Making one takes the server about 15 seconds.'), new Feature('sharing.invites', 'Invite people', 'Ten ready posts with a picture for each kind of member, to share anywhere.'), new Feature('sharing.canva', 'Canva promotion', 'A flyer or a post in Canva: templates, and the photos, words and link of the home to take along.'), new Feature('sharing.top', 'Top sharers', 'Who brought the most people to a home, a suburb or an agency. For agents, agencies and HQ.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('sharing.reels-day', 'Reels one member can make in a day', 'Each one takes the server about 15 seconds.', 'integer', 10, ['min:1', 'max:100'], normal: [3, 30]),
            new SettingDefinition('sharing.reels-keep', 'Delete a reel after this many days', 'The member saved it by then. It can be made again.', 'integer', 7, ['min:1', 'max:60'], normal: [2, 30]),
            new SettingDefinition('sharing.ad', 'The mark on a post, for a person', 'It must start with "Ad", because someone may earn. One word is enough to be seen. Ask the lawyer before you change it.', 'text', 'Ad', ['required', 'regex:/^(Ad|Advertisement|Paid partnership)\b/', 'max:160'], isSensitive: true),
            new SettingDefinition('sharing.ad-group', 'The mark on a post, for a group', 'Write {group} where the name goes.', 'text', 'Ad. Supports {group}', ['required', 'regex:/^(Ad|Advertisement|Paid partnership)\b.*\{group\}/', 'max:160'], isSensitive: true),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return app(Features::class)->enabled('sharing.top', auth()->user()) ? [new MenuItem('Top sharers', '/admin/top-sharers', 'top', 15, StaffArea::People)] : [];
        }

        $invites = app(Features::class)->enabled('sharing.invites', auth()->user());
        $top = in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && app(Features::class)->enabled('sharing.top', auth()->user());
        $earn = app(Features::class)->enabled('sharing.earn', auth()->user());
        $canva = in_array($role->role, CanvaController::ROLES, true) && app(Features::class)->enabled('sharing.canva', auth()->user());

        return [...($earn ? [new MenuItem('Share and earn', '/share', 'earn', in_array($role->role, [Role::Socialiser, Role::Community], true) ? 11 : 13)] : []), ...($invites ? [new MenuItem('Invite people', '/share/invite', 'invite', 13)] : []), new MenuItem('My shares', '/shares', 'shares', 13), ...($top ? [new MenuItem('Top sharers', '/top-sharers', 'top', 15)] : []), ...($canva ? [new MenuItem('Canva promotion', '/share/canva', 'design', 13)] : [])];
    }

    public function boot(): void
    {
        Inertia::share('earn', fn (): bool => app(Features::class)->enabled('module.sharing', auth()->user()) && app(Features::class)->enabled('sharing.earn', auth()->user()));
        Inertia::share('ad', fn (): ?string => auth()->user() === null ? null : app(Links::class)->ad(auth()->user(), null));
    }

    public function listeners(): array
    {
        return ['lead.won' => [OnLeadWon::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function bindings(): array
    {
        return [ShareTrail::class => Trail::class, Studio::class => Maker::class, ShareLinks::class => Links::class];
    }

    public function commands(): array
    {
        return [SharingClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('sharing:clock')->dailyAt('03:40')->onOneServer();
    }

    public function help(): string
    {
        return SharingHelp::class;
    }

    public function today(): string
    {
        return SharingToday::class;
    }

    public function samples(): string
    {
        return SharingSamples::class;
    }
}
