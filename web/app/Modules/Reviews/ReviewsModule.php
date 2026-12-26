<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Modules\Reviews\Contracts\AgentStars;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class ReviewsModule extends Module
{
    public function key(): string
    {
        return 'reviews';
    }

    public function name(): string
    {
        return 'Reviews of agents';
    }

    public function description(): string
    {
        return 'Stars and words from people who sold, bought, rented or visited with an agent. The agent can answer, and SRE decides about complaints.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('reviews.after-days', 'Days after the sale before we ask', 'Everyone who sold, bought or rented gets one email and one reminder.', 'integer', 3, ['min:0', 'max:60'], normal: [1, 14]),
            new SettingDefinition('reviews.months', 'Months to write a review', 'After that it is too long ago.', 'integer', 12, ['min:1', 'max:36'], normal: [6, 24]),
            new SettingDefinition('reviews.invites', 'Past clients an agent may ask in a day', 'For clients who are not on SRE. These reviews say that the agent asked.', 'integer', 20, ['min:0', 'max:200'], normal: [5, 50]),
            new SettingDefinition('reviews.hours', 'Hours to look at a review', 'For a review or complaint that waits for SRE.', 'integer', 24, ['min:1', 'max:240'], normal: [4, 72]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return match ($role->role) {
            Role::Admin => [new MenuItem('Reviews', '/admin/reviews', 'reviews', 23, StaffArea::Support)],
            Role::Advertiser => [],
            default => [new MenuItem('Reviews', '/reviews', 'reviews', 34)],
        };
    }

    public function bindings(): array
    {
        return [AgentStars::class => Stars::class];
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnHomeEnded::class], 'lead.won' => [OnBuyerNamed::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [SendAsks::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('reviews:ask')->timezone('Australia/Melbourne')->dailyAt('10:10')->onOneServer();
    }

    public function work(): string
    {
        return ReviewsWork::class;
    }

    public function today(): string
    {
        return ReviewsToday::class;
    }

    public function samples(): string
    {
        return ReviewsSamples::class;
    }
}
