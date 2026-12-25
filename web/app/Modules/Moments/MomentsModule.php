<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Models\User;
use App\Modules\Moments\Contracts\SoldAddress;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class MomentsModule extends Module
{
    public function key(): string
    {
        return 'moments';
    }

    public function name(): string
    {
        return 'Moments to share';
    }

    public function description(): string
    {
        return 'Congratulates sellers, agents, buyers and people who share, with a picture, a reel and words to post.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('moments.saves', 'Many people saved a home: from this many', 'The seller and the agent hear it once for each home.', 'integer', 100, ['min:5', 'max:10000'], normal: [20, 500]),
            new SettingDefinition('moments.day', 'Moments of one kind for one person in a day', 'So a CRM that brings 300 homes is not 300 congratulations.', 'integer', 5, ['min:1', 'max:50'], normal: [2, 10]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [] : [new MenuItem('Moments', '/moments', 'moments', 14)];
    }

    public function boot(): void
    {
        // The pop-up in the back office.
        Inertia::share('moment', function (): ?array {
            $user = auth()->user();

            return $user instanceof User && app(Features::class)->enabled('module.moments', $user) ? app(MomentsController::class)->next($user) : null;
        });
    }

    public function bindings(): array
    {
        return [SoldAddress::class => Cards::class];
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnHomeMoved::class], 'lead.won' => [OnBuyerNamed::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [MomentsClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('moments:day')->timezone('Australia/Melbourne')->dailyAt('07:30')->onOneServer();
    }
}
