<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Modules\Ledger\Contracts\Explains;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureAgencyMay;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Settings\Settings;
use Illuminate\Console\Scheduling\Schedule;

final class ReferralsModule extends Module
{
    public function key(): string
    {
        return 'referrals';
    }

    public function name(): string
    {
        return 'Refer someone';
    }

    public function description(): string
    {
        return 'A member sends somebody who wants to buy, rent, sell or invest. A buyer or tenant goes to an agent. A seller or investor goes to SRE, who passes it on to the agent whom the member chose.';
    }

    public function features(): array
    {
        return [
            new Feature('referrals.bonus', 'Seller bonus', 'An agent agrees to a part of the sold price. When the home of a referred seller is sold, they get an invoice, and it is divided over six levels. Open it only after the lawyer said yes.'),
            new Feature('referrals.tenant', 'Tenant bonus', 'When a commercial property that came from a lead is let, the agent gets an invoice of one week of rent, and it is divided over the levels. A home for rent has none. Open it only after the lawyer said yes.'),
            new Feature('referrals.pay', 'Seller and tenant bonus in wallets', 'The parts come into the wallets of members. While this is off, they are only shown. Open it only after the lawyer and the accountant said yes.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('referrals.code', 'The person gives a code before a lead goes out', 'On: a code goes to the mobile of the buyer, tenant, seller or investor. They read it to the sender, so we know they are real and agree. It needs the text service.', 'boolean', true),
            new SettingDefinition('referrals.days', 'Days that an agent has to accept a lead', 'After that it goes back to the member, who chooses another agent.', 'integer', 3, ['min:1', 'max:30']),
            new SettingDefinition('referrals.hours', 'Hours to pass on a referred seller', 'Then it is late in the list of SRE. A member who has to choose another agent gets the same time, and then SRE calls them.', 'integer', 24, ['min:1', 'max:240']),
            new SettingDefinition('referrals.least', 'Lowest seller bonus, in hundredths of a percent of the sold price', 'Such as 15 for 0.15%. SRE can set another one for an agent. The agent can go higher, never lower.', 'integer', 15, ['min:1', 'max:500'], normal: [10, 100]),
            new SettingDefinition('referrals.agency-pays', 'The agency pays the fee for a lead', 'Off: the agent who took the lead gets the invoice, and pays it. On: the agency of that agent gets it, unless the agent always pays alone. It counts for new invoices.', 'boolean', false),
            new SettingDefinition('referrals.wait-days', 'Days before a seller or tenant bonus is ready', 'Counted from the day the invoice is paid, in case money goes back.', 'integer', 14, ['min:0', 'max:120'], normal: [7, 60]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        $four = fn (string $page, ?StaffArea $area = null): array => array_map(fn (Kind $one): MenuItem => new MenuItem("{$one->label()} leads", "{$page}?kind={$one->value}", 'leads', 24, $area), Kind::cases());

        return match (true) {
            $role->role === Role::Admin => [...$four('/admin/referrals', StaffArea::People), new MenuItem('Seller lead value', '/admin/lead-values', 'rewards', 25, StaffArea::People), new MenuItem('SRB distribution', '/admin/seller-bonus', 'rewards', 20, StaffArea::Money), new MenuItem('TRB distribution', '/admin/tenant-bonus', 'rewards', 20, StaffArea::Money)],
            // An agency looks after its agents. The leads themselves belong to the agents.
            $role->status !== 'active' || $role->role === Role::Agency || ! EnsureAgencyMay::isRole($role->role, app(Settings::class), 'leads.by-agency') => [],
            $role->role === Role::Agent => [...$four('/refer'), ...(app(Features::class)->enabled('referrals.bonus') ? [new MenuItem('Seller lead value', '/refer/value', 'rewards', 25)] : [])],
            self::hasBoard($role->role) => [new MenuItem('Refer someone', '/refer', 'refer', 24)],
            default => $four('/refer'),
        };
    }

    /** Whoever has a board of leads sends a person to a colleague here. For everyone else this page is their leads. */
    public static function hasBoard(Role $role): bool
    {
        return in_array($role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true);
    }

    public function commands(): array
    {
        return [Forget::class, Settle::class, Expire::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('referrals:forget')->dailyAt('03:55')->onOneServer();
        $schedule->command('referrals:expire')->hourly()->onOneServer();
        $schedule->command('referrals:settle')->dailyAt('04:05')->onOneServer();
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnListingChanged::class], 'billing.received' => [OnReceipt::class], 'billing.changed' => [OnReceipt::class], 'lead.won' => [OnTenantMoved::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function work(): string
    {
        return ReferralsWork::class;
    }

    public function samples(): string
    {
        return ReferralsSamples::class;
    }

    public function boot(): void
    {
        app()->tag(BonusReasons::class, Explains::class);
    }
}
