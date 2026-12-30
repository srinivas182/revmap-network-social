<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Features\Feature;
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
        return 'A member sends somebody who wants to buy, rent, sell or invest. A buyer or tenant goes to an agent. A seller or investor goes to SRE, who finds the agent.';
    }

    public function features(): array
    {
        return [
            new Feature('referrals.bonus', 'Seller bonus', 'An agent agrees to a part of the sold price. When the home of a referred seller is sold, they get an invoice, and it is divided over eight levels. Open it only after the lawyer said yes.'),
            new Feature('referrals.tenant', 'Tenant bonus', 'An agent agrees to a sum when they accept a referred tenant. When the tenant moves in, they get an invoice, and it is divided over the levels. Open it only after the lawyer said yes.'),
            new Feature('referrals.pay', 'Seller and tenant bonus in wallets', 'The parts come into the wallets of members. While this is off, they are only shown. Open it only after the lawyer and the accountant said yes.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('referrals.code', 'The person gives a code before a lead goes out', 'On: a code goes to the mobile of the buyer, tenant, seller or investor. They read it to the sender, so we know they are real and agree. It needs the text service.', 'boolean', true),
            new SettingDefinition('referrals.hours', 'Hours to find an agent for a referred seller', 'Then it is late in the list of SRE.', 'integer', 24, ['min:1', 'max:240']),
            new SettingDefinition('referrals.least', 'Lowest seller bonus, in hundredths of a percent of the sold price', 'Such as 25 for 0.25%. An agent can agree to more, never to less.', 'integer', 25, ['min:1', 'max:500'], normal: [10, 100]),
            new SettingDefinition('referrals.tenant-least', 'Lowest tenant bonus, in dollars with GST', 'An agent can agree to more, never to less.', 'integer', 100, ['min:1', 'max:20000'], normal: [50, 1000]),
            new SettingDefinition('referrals.wait-days', 'Days before a seller or tenant bonus is ready', 'Counted from the day the invoice is paid, in case money goes back.', 'integer', 14, ['min:0', 'max:120'], normal: [7, 60]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Leads', '/admin/referrals', 'leads', 13, StaffArea::People), new MenuItem('SRB distribution', '/admin/seller-bonus', 'rewards', 20, StaffArea::Money), new MenuItem('TRB distribution', '/admin/tenant-bonus', 'rewards', 20, StaffArea::Money)] : ($role->status === 'active' && EnsureAgencyMay::isRole($role->role, app(Settings::class), 'leads.by-agency') ? [self::hasBoard($role->role) ? new MenuItem('Refer someone', '/refer', 'refer', 24) : new MenuItem('Leads', '/refer', 'leads', 24)] : []);
    }

    /** Whoever has a board of leads sends a person to a colleague here. For everyone else this page is their leads. */
    public static function hasBoard(Role $role): bool
    {
        return in_array($role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true);
    }

    public function commands(): array
    {
        return [Forget::class, Settle::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('referrals:forget')->dailyAt('03:55')->onOneServer();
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
}
