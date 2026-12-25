<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use App\Modules\Ideas\Contracts\FaultDesk;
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

final class IdeasModule extends Module
{
    public function key(): string
    {
        return 'ideas';
    }

    public function name(): string
    {
        return 'Ideas and issues';
    }

    public function description(): string
    {
        return 'Every member can send an idea or say what is wrong, see each step, and is thanked when it is live.';
    }

    public function features(): array
    {
        return [new Feature('ideas.wall', 'Recognition wall', 'A public page with the names of people whose ideas went live, only after they say yes. It never shows what the idea was.')];
    }

    public function settings(): array
    {
        return [
            ...array_map(fn (string $level, int $credits): SettingDefinition => new SettingDefinition("ideas.prize-{$level}", "AI credits, {$level}", $level === 'critical' ? 'For someone who found a critical issue. The first person who told us gets them once it is fixed and holds.' : "For an issue that is {$level}, or an idea with a {$level} need.", 'integer', $credits, ['min:0', 'max:10000']), array_keys(Desk::PRIZES), Desk::PRIZES),
            new SettingDefinition('ideas.month-most', 'Most credits for one person in a month', 'After that they still get the thank-you and the wall.', 'integer', 150, ['min:0', 'max:100000'], normal: [50, 1000]),
            new SettingDefinition('ideas.watch-hours', 'Hours to watch a fix before we thank people', 'If the fault comes back in that time, it opens again and nobody is thanked too early.', 'integer', 24, ['min:1', 'max:336'], normal: [12, 72]),
            new SettingDefinition('ideas.pack-days', 'Days that a work pack is kept', 'Then the file is deleted.', 'integer', 14, ['min:1', 'max:90'], normal: [3, 30]),
            new SettingDefinition('ideas.signed-by', 'Who signs the thank-you email', 'The name of a person who agreed to it. Empty: the team at Social Real Estate.', 'text', '', ['nullable', 'max:80']),
            new SettingDefinition('ideas.signed-as', 'Their role, under the name', 'Such as: Founder, Social Real Estate.', 'text', '', ['nullable', 'max:80']),
            new SettingDefinition('ideas.hours', 'Hours to look at a new idea', 'Then it is late in the list of SRE. A security report always has 4 hours.', 'integer', 72, ['min:1', 'max:720']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Ideas', '/admin/ideas', 'ideas', 21, StaffArea::Ideas), new MenuItem('Send an idea', '/ideas', 'idea', 97)] : [new MenuItem('Ideas', '/ideas', 'idea', 62)];
    }

    public function commands(): array
    {
        return [FollowFixes::class, SendSummaries::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('ideas:follow')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('ideas:summary')->dailyAt('07:30')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function bindings(): array
    {
        return [FaultDesk::class => Faults::class];
    }

    public function listeners(): array
    {
        return ['idea.came' => [FindSame::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function work(): string
    {
        return IdeasWork::class;
    }

    public function answers(): string
    {
        return IdeaAnswers::class;
    }

    public function boot(): void
    {
        Inertia::share('wall', fn (): bool => app(Features::class)->enabled('module.ideas', auth()->user()) && app(Features::class)->enabled('ideas.wall', auth()->user()));
        // The pop-up in the back office.
        Inertia::share('thanked', function (): ?array {
            $user = auth()->user();

            return $user instanceof User && app(Features::class)->enabled('module.ideas', $user) ? IdeasController::unseen($user) : null;
        });
    }

    public function launch(): string
    {
        return IdeasGates::class;
    }
}
