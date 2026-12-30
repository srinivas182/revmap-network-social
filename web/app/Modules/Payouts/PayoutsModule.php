<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Payouts\Contracts\BankDetails;
use App\Modules\Payouts\Contracts\OrganisationPayouts;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class PayoutsModule extends Module
{
    public function key(): string
    {
        return 'payouts';
    }

    public function name(): string
    {
        return 'Tax and payments to members';
    }

    public function description(): string
    {
        return 'Members give their tax details and move money to their bank. One person at SRE prepares each payment, and another agrees.';
    }

    public function features(): array
    {
        return [new Feature('payouts.send', 'Send money to the bank', 'HQ can agree to payments, by bank file or through Stripe. Turn it on only when the accountant has approved the tax rules.')];
    }

    public function settings(): array
    {
        $money = ['min:0', 'max:10000000'];

        return [
            new SettingDefinition('payouts.accountant', 'Accountant who approved the tax rules', 'Name and date. Without it, no money goes to a bank.', 'text', '', ['nullable', 'max:120'], isSensitive: true),
            new SettingDefinition('payouts.hold-back', 'Percent held back without an ABN', 'The highest tax rate plus the Medicare levy. It goes to the tax office.', 'integer', 47, ['min:0', 'max:60'], isSensitive: true, normal: [45, 49]),
            new SettingDefinition('payouts.hold-over', 'Hold back when more than, in dollars', 'Counted for each person over the whole tax year.', 'integer', 75, ['min:0', 'max:1000'], isSensitive: true, normal: [50, 100]),
            new SettingDefinition('payouts.gst-rate', 'GST in percent', 'For members who are registered for GST.', 'integer', 10, ['min:0', 'max:30'], isSensitive: true, normal: [10, 15]),
            new SettingDefinition('payouts.gst-on-top', 'Pay GST on top of a reward', 'On: a member who is registered gets the reward plus GST. Off: the GST is inside the reward. Ask the accountant.', 'boolean', false, isSensitive: true),
            new SettingDefinition('payouts.least', 'Smallest payment, in dollars', 'Below this, money stays in the wallet.', 'integer', 20, $money, normal: [1, 200]),
            new SettingDefinition('payouts.most', 'Most for one person in a week, in dollars', 'They can ask SRE for more.', 'integer', 10000, $money, isSensitive: true, normal: [500, 50000]),
            new SettingDefinition('payouts.batch-most', 'Most in one go, in dollars', 'For all payments that go to the bank together.', 'integer', 50000, $money, isSensitive: true, normal: [1000, 200000]),
            new SettingDefinition('payouts.large', 'A large payment starts at, in dollars', 'Then two people must agree, besides the one who prepared it.', 'integer', 5000, $money, isSensitive: true, normal: [500, 20000]),
            new SettingDefinition('payouts.hobby-look', 'Look twice at a hobby above, in dollars', 'Someone who signed that it is a hobby, and earns more than this in a tax year.', 'integer', 2000, $money, normal: [500, 10000]),
            new SettingDefinition('payouts.bank-days', 'Days before a new bank account is paid', 'It stops a thief who changed the account.', 'integer', 3, ['min:0', 'max:30'], isSensitive: true, normal: [2, 14]),
            new SettingDefinition('payouts.odd-times', 'Look twice when a payment is this many times the usual', 'Compared with what this member was paid before.', 'integer', 3, ['min:2', 'max:50'], normal: [2, 5]),
            new SettingDefinition('payouts.odd-first', 'Look twice at a first payment from, in dollars', 'For someone who was never paid before.', 'integer', 1000, $money, normal: [200, 3000]),
            new SettingDefinition('payouts.hours', 'Hours to prepare or agree', 'Then it is late in the list of SRE.', 'integer', 48, ['min:1', 'max:240']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Payments', '/admin/payouts', 'payouts', 20, StaffArea::Money)] : [];
    }

    public function bindings(): array
    {
        return [OrganisationPayouts::class => Organisation::class, BankDetails::class => BankCard::class];
    }

    public function commands(): array
    {
        return [FollowPayments::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('payouts:follow')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
        $schedule->command('payouts:follow --late')->dailyAt('10:40')->timezone('Australia/Melbourne')->withoutOverlapping(60)->onOneServer();
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function samples(): string
    {
        return PayoutsSamples::class;
    }

    public function work(): string
    {
        return PayoutsWork::class;
    }

    public function answers(): string
    {
        return PayoutAnswers::class;
    }

    public function help(): string
    {
        return PayoutsHelp::class;
    }
}
