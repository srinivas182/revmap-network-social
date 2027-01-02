<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Ledger\Contracts\MoreComing;
use App\Modules\Subscriptions\Contracts\Subscribers;
use App\Modules\Subscriptions\Contracts\SubscriptionShares;
use App\Platform\Features\Audience;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class SubscriptionsModule extends Module
{
    public function key(): string
    {
        return 'subscriptions';
    }

    public function name(): string
    {
        return 'Subscriptions';
    }

    public function description(): string
    {
        return 'Agents and agencies pay by the month or by the year, after some free days. A part goes to the people who invited them.';
    }

    /** Srini, 28 December 2026: on from the start, with percentages that SRE can change. */
    public function defaultAudience(): Audience
    {
        return Audience::Everyone;
    }

    public function features(): array
    {
        return [new Feature('subscriptions.pay', 'Subscription shares in wallets', 'The parts of a paid subscription come into the wallets of members. While this is off, they are only shown to SRE.', Audience::Everyone)];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('subscriptions.needed', 'A subscription is needed to publish a new home', 'Off: agents can go on without paying. Homes that are on the site always stay there.', 'boolean', true),
            new SettingDefinition('subscriptions.locks', 'Without a subscription, the work pages of agents are closed', 'Dashboard, leads, contacts, campaigns and more wait until it is paid. Enquiries, messages, visits and homes stay open, so buyers get their answers.', 'boolean', true),
            new SettingDefinition('subscriptions.grace', 'Days to pay after a card did not work', 'Everything works as before in these days.', 'integer', 7, ['min:1', 'max:60'], normal: [3, 21]),
            new SettingDefinition('subscriptions.wait-days', 'Days before a share is ready', 'Counted from the payment, in case money goes back.', 'integer', 14, ['min:0', 'max:120'], normal: [7, 60]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return [new MenuItem('Subscription plan', '/admin/subscriptions', 'subscriptions', 19, StaffArea::Money)];
        }

        $has = $role->approved && app(Features::class)->enabled('module.subscriptions', auth()->user()) && ! app(Subscriptions::class)->isCovered($role) && ($role->role !== Role::Agency || $role->maySpend()) && app(Subscriptions::class)->plan($role->role) !== null;

        return $has ? [new MenuItem('Subscription', '/subscription', 'subscriptions', 41)] : [];
    }

    public function bindings(): array
    {
        return [Subscribers::class => Subscriptions::class, SubscriptionShares::class => MyShares::class];
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'billing.dropped' => [OnDropped::class], 'billing.received' => [OnReceipt::class], 'billing.changed' => [OnReceipt::class]];
    }

    public function commands(): array
    {
        return [Look::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('subscriptions:look')->dailyAt('08:10')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function boot(): void
    {
        app()->tag(SubscriptionReasons::class, Explains::class);
        app()->tag(ComingShares::class, MoreComing::class);
    }
}
