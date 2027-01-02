<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Ledger\Contracts\ComingMoney;
use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Modules\Rewards\Contracts\Earnings;
use App\Modules\Rewards\Contracts\GivenAway;
use App\Modules\Rewards\Contracts\MayEarn;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class RewardsModule extends Module
{
    public function key(): string
    {
        return 'rewards';
    }

    public function name(): string
    {
        return 'Rewards';
    }

    public function description(): string
    {
        return 'Divides a part of what customers pay among people who introduced them or shared a home.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [new Feature('rewards.on', 'Rewards', 'Counts rewards from each payment, and gives members their rewards page. Needs a live rule. Payments made while this is off earn nothing.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('rewards.advice', 'Who approved paying rewards', 'The lawyer and the date, such as: Sample Lawyers, 3 March 2027. No rule can start without it.', 'text', null, ['max:160'], isSensitive: true),
            new SettingDefinition('rewards.social', 'Social fee, percent of a package', 'Used when a package has one price and not two parts.', 'integer', 50, ['min:0', 'max:100'], isSensitive: true),
            new SettingDefinition('rewards.with-gst', 'Percentages count from the price with GST', 'On: 40% of $1,000 is $400, and the GST comes out of the part of SRE. Off: the GST is taken off first.', 'boolean', true, isSensitive: true),
            new SettingDefinition('rewards.rental-homes', 'People earn for sharing a home for rent', 'Off: only homes for sale and commercial rentals have a bonus for sharing. Tenants are easy to find now, so it is not needed.', 'boolean', false),
            new SettingDefinition('rewards.rental-payout', 'A home for rent: percent of the fee that is paid out', 'To the person who introduced the customer, and five levels above, in the usual proportion. A home for rent has no marketing part. SRE keeps the rest.', 'integer', 30, ['min:0', 'max:80'], isSensitive: true, normal: [10, 50]),
            new SettingDefinition('rewards.device-people', 'Hold a reward when this many people asked from one browser', 'A family may share one computer, so 2 is normal.', 'integer', 3, ['min:2', 'max:50']),
            new SettingDefinition('rewards.hour-people', 'Hold a reward when a link gets more visitors than this in an hour', 'A popular post can bring many. A person looks, and nothing is lost.', 'integer', 60, ['min:5', 'max:10000']),
            new SettingDefinition('rewards.check-hours', 'Check a reward within this many hours', 'Later than this, it counts as late in To decide.', 'integer', 48, ['min:1', 'max:336']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Rewards', '/admin/rewards', 'rewards', 19, StaffArea::Money), new MenuItem('Engagement', '/engagement', 'pulse', 19, StaffArea::Money), new MenuItem('Buyer distribution', '/admin/rewards/rules', 'rewards', 19, StaffArea::Money)] : (app(Features::class)->enabled('rewards.on', auth()->user()) ? [new MenuItem('My rewards', '/rewards', 'rewards', 14)] : []);
    }

    public function listeners(): array
    {
        return ['billing.received' => [OnReceived::class], 'billing.changed' => [OnReceiptChanged::class], 'listing.changed' => [OnListingChanged::class], 'billing.package-closed' => [OnPackageClosed::class]];
    }

    public function bindings(): array
    {
        return [ComingMoney::class => Coming::class, GivenAway::class => Shares::class, BonusPlan::class => Raise::class, Earnings::class => Earned::class, MayEarn::class => Payable::class];
    }

    public function commands(): array
    {
        return [RunRewards::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('rewards:run')->everyFiveMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('rewards:run --all')->dailyAt('02:50')->withoutOverlapping(50)->onOneServer();
    }

    public function today(): string
    {
        return RewardsToday::class;
    }

    public function work(): string
    {
        return RewardsWork::class;
    }

    public function sensitive(): array
    {
        return ['reward.live' => GoLive::class];
    }

    public function figures(): string
    {
        return RewardsFigures::class;
    }

    public function help(): string
    {
        return RewardsHelp::class;
    }

    public function samples(): string
    {
        return RewardsSamples::class;
    }

    public function boot(): void
    {
        app()->tag(RewardReasons::class, Explains::class);
    }
}
