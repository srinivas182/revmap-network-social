<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Contracts\Debts;
use App\Modules\Billing\Contracts\Dues;
use App\Modules\Billing\Contracts\HomeBills;
use App\Modules\Billing\Contracts\HomePrices;
use App\Modules\Billing\Contracts\Invoices;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Billing\Contracts\PackagePrices;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Billing\Contracts\PrepaidPackages;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Billing\Contracts\SellingFees;
use App\Modules\Billing\Contracts\SpotPrices;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Billing\Contracts\UnusedDays;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class BillingModule extends Module
{
    public function key(): string
    {
        return 'billing';
    }

    public function name(): string
    {
        return 'Packages and payments';
    }

    public function description(): string
    {
        return 'The four listing packages, AI credits and local adverts, with card and bank payments, invoices and refunds.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('billing.on', 'Buying and paying online', 'People can buy packages, credits and adverts. Needs Stripe in Integrations, and your business name and ABN in the settings.'),
            new Feature('billing.packages', 'A home needs a package', 'New homes, also from a CRM, wait as drafts until a package is chosen and paid. Homes that are already on the site stay.'),
            new Feature('billing.codes', 'Discount codes', 'A box for a code when paying. You make the codes in Admin, Packages.'),
            new Feature('billing.settlement', 'Pay at settlement', 'Agents and sellers may choose a lender that pays SRE now, and pay the lender when the home settles. Needs the agreement with the lender, the yes of the lawyer, and the link where people apply.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('billing.seller-name', 'Business name on invoices', 'The legal name that sells.', 'text', null, ['max:120'], isSensitive: true),
            new SettingDefinition('billing.seller-abn', 'ABN on invoices', '11 numbers.', 'text', null, ['regex:/^[0-9 ]{11,14}$/'], isSensitive: true),
            new SettingDefinition('billing.seller-address', 'Address on invoices', 'One line.', 'text', null),
            new SettingDefinition('billing.seller-email', 'Email on invoices', 'Where people ask about an invoice.', 'email', null),
            new SettingDefinition('billing.gst', 'Prices include GST', 'On when the business is registered for GST.', 'boolean', true, isSensitive: true),
            new SettingDefinition('billing.payto', 'Pay with PayTo', 'Pay straight from a bank app. Turn it on in Stripe first.', 'boolean', false),
            new SettingDefinition('billing.debit', 'Pay with direct debit', 'For listing packages. Turn it on in Stripe first. Money takes some days.', 'boolean', false),
            new SettingDefinition('billing.lender-name', 'Pay at settlement: name of the lender', 'As people read it when they pay.', 'text', 'Property.Credit', ['max:80']),
            new SettingDefinition('billing.lender-link', 'Pay at settlement: where people apply', 'The page of the lender. The number of the order and the sum are added to it. Without it nobody sees this way to pay.', 'text', null, ['url:https', 'max:300']),
            new SettingDefinition('billing.account-fee', 'Admin fee for a 30 day account, in %', 'For an agency that publishes now and pays on the monthly bill. Whoever pays at once pays no fee. SRE keeps the fee: nobody earns from it. 0 means no fee. What is bought already does not change.', 'integer', 5, ['min:0', 'max:100'], normal: [0, 15]),
            new SettingDefinition('billing.refund-hours', 'Answer a refund question within this many hours', 'Also for a refund that did not go through.', 'integer', 48, ['min:1', 'max:168']),
            new SettingDefinition('billing.second-person-from', 'Refunds from this many dollars need a second person', 'Counts all refunds of one invoice together.', 'integer', 500, ['min:0', 'max:100000'], isSensitive: true),
            new SettingDefinition('billing.owner-months', 'Months that an owner may use a paid package', 'From the day the home is listed, with any agent, until the home is sold. Packages that are paid already keep their day.', 'integer', 12, ['min:1', 'max:60'], normal: [6, 24], isSensitive: true),
            new SettingDefinition('billing.back-days', 'Days that an agent may bring back a home without a new package', 'After taking it off the market. So a mistake costs nothing. After these days a new package is needed.', 'integer', 1, ['min:0', 'max:90'], normal: [0, 14], isSensitive: true),
            new SettingDefinition('billing.pay-days', 'Days to pay an invoice', 'For someone with no saved card.', 'integer', 7, ['min:1', 'max:60']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => [
                new MenuItem('Money', '/admin/money', 'money', 19, StaffArea::Money),
                new MenuItem('Listing plan', '/admin/packages?show=homes', 'packages', 19, StaffArea::Money),
                new MenuItem('Early Access plan', '/admin/packages/plan/early', 'early', 19, StaffArea::Money),
                new MenuItem('Advertisement plan', '/admin/packages?show=adverts', 'adverts', 19, StaffArea::Money),
                new MenuItem('Offer plan', '/admin/packages?show=offers', 'offers', 19, StaffArea::Money),
                new MenuItem('Boost and Featured', '/admin/packages?show=seen', 'boosts', 19, StaffArea::Money),
                new MenuItem('AI credits', '/admin/packages?show=credits', 'ai', 19, StaffArea::Money),
                new MenuItem('All invoices', '/admin/invoices', 'reports', 19, StaffArea::Money),
                new MenuItem('Agent subscription', '/admin/invoices?kind=subscription', 'subscriptions', 19, StaffArea::Money),
                new MenuItem('Property invoice', '/admin/invoices?kind=property', 'listings', 19, StaffArea::Money),
                new MenuItem('Seller Paid invoice', '/admin/invoices?kind=seller', 'sellers', 19, StaffArea::Money),
                ...(app(Features::class)->enabled('stays.fee') ? [new MenuItem('Stays invoice', '/admin/invoices?kind=stay', 'stays', 19, StaffArea::Money)] : []),
                new MenuItem('Early Access invoice', '/admin/invoices?kind=early', 'early', 19, StaffArea::Money),
            ],
            // An agent always has them: what the agent pays alone, and with the right to see money also what the agency pays.
            $role->role === Role::Agent && app(Features::class)->enabled('billing.on', auth()->user()) => [
                new MenuItem('Invoices', '/billing', 'money', 58),
                new MenuItem('Early Access invoice', '/billing?show=early', 'early', 58),
                new MenuItem('Subscription invoice', '/billing?show=subscription', 'subscriptions', 58),
            ],
            $role->can(Permission::Billing) && in_array($role->role, [Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser, Role::Seller], true) && app(Features::class)->enabled('billing.on', auth()->user()) => [
                new MenuItem('Invoices', '/billing', 'money', 58),
            ],
            // A buyer or a member who bought Early Access wants the invoice too. Nobody else sees an empty page.
            app(Features::class)->enabled('billing.on', auth()->user()) && Payer::query()->where('user_id', auth()->id())->exists() => [new MenuItem('Invoices', '/billing', 'money', 58)],
            default => [],
        };
    }

    public function listeners(): array
    {
        return ['listing.changed' => [OnListingChanged::class]];
    }

    public function commands(): array
    {
        return [RunBilling::class, SendToXero::class, LookAtPackages::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('events:try-again')->hourlyAt(7)->withoutOverlapping(30)->onOneServer();
        $schedule->command('billing:run')->everyTenMinutes()->withoutOverlapping(9)->onOneServer();
        $schedule->command('billing:packages')->dailyAt('06:20')->timezone('Australia/Melbourne')->onOneServer();
        $schedule->command('billing:xero')->everyFifteenMinutes()->withoutOverlapping(14)->onOneServer();
    }

    public function bindings(): array
    {
        return [HomeBills::class => SeenBills::class, PackageLife::class => Again::class, UnusedDays::class => DayRate::class, PrepaidPackages::class => Shelf::class, Receipts::class => Journal::class, Debts::class => Owed::class, SpotPrices::class => AdvertPrices::class, HomePrices::class => HomeFees::class, PackagePrices::class => FullPrices::class, SellingFees::class => PublicFees::class, Till::class => Checkout::class, Invoices::class => Agreed::class, Dues::class => MemberDues::class, Packages::class => Checkout::class];
    }

    public function answers(): string
    {
        return PriceAnswers::class;
    }

    public function overview(): string
    {
        return BillingOverview::class;
    }

    public function finds(): string
    {
        return BillingFinds::class;
    }

    public function work(): string
    {
        return BillingWork::class;
    }

    public function sensitive(): array
    {
        return ['billing.refund' => GiveRefund::class, 'billing.monthly' => SetMonthly::class];
    }

    public function figures(): string
    {
        return BillingFigures::class;
    }

    public function samples(): string
    {
        return BillingSamples::class;
    }
}
